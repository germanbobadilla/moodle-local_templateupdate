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

use local_templateupdate\local\jobs;

/**
 * Tests for the import records, the course lock and the deleted course observer.
 *
 * @package    local_templateupdate
 * @category   test
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_templateupdate\local\jobs
 * @covers     \local_templateupdate\observer
 */
final class jobs_test extends \advanced_testcase {

    public function test_start_record_finish(): void {
        global $DB;
        $this->resetAfterTest();
        $job = jobs::start(10, 20, 30, [(object) ['cmid' => 1]], null);
        $record = $DB->get_record('local_templateupdate_jobs', ['id' => $job->id]);
        $this->assertSame(jobs::RUNNING, $record->status);
        $this->assertNull($record->runasid);
        $this->assertSame('[{"cmid":1}]', $record->items);

        jobs::record($job, [(object) ['name' => 'A', 'action' => 'added']]);
        $this->assertCount(1, json_decode($DB->get_field('local_templateupdate_jobs', 'results', ['id' => $job->id])));

        jobs::finish($job, [(object) ['name' => 'A', 'action' => 'added'], (object) ['name' => 'B', 'error' => 'x']]);
        $record = $DB->get_record('local_templateupdate_jobs', ['id' => $job->id]);
        $this->assertSame(jobs::DONE, $record->status);
        $this->assertNotEmpty($record->timefinished);

        $failed = jobs::start(10, 20, 30, [], 2);
        jobs::finish($failed, [(object) ['name' => 'B', 'error' => 'x']]);
        $this->assertSame(jobs::FAILED, $DB->get_field('local_templateupdate_jobs', 'status', ['id' => $failed->id]));
    }

    public function test_for_course_and_interrupted(): void {
        global $DB;
        $this->resetAfterTest();
        $first = jobs::start(10, 20, 30, [], null);
        $second = jobs::start(10, 21, 30, [], null);
        jobs::start(11, 20, 30, [], null);
        $this->assertSame([$second->id, $first->id], array_keys(jobs::for_course(10)));

        $this->assertFalse(jobs::interrupted($DB->get_record('local_templateupdate_jobs', ['id' => $first->id])));
        $DB->set_field('local_templateupdate_jobs', 'timestarted', time() - jobs::INTERRUPTED_AFTER - 1, ['id' => $first->id]);
        $this->assertTrue(jobs::interrupted($DB->get_record('local_templateupdate_jobs', ['id' => $first->id])));
        jobs::finish($first, []);
        $this->assertFalse(jobs::interrupted($DB->get_record('local_templateupdate_jobs', ['id' => $first->id])));
    }

    public function test_one_import_per_course(): void {
        global $CFG;
        $this->resetAfterTest();
        // MariaDB's locks are re-entrant within one connection; two requests have two. Row locks
        // behave the same in one process as across requests.
        $CFG->lock_factory = '\core\lock\db_record_lock_factory';
        $lock = jobs::lock(10);
        $this->assertNotNull($lock);
        $other = jobs::lock(11);
        $this->assertNotNull($other);
        $this->assertNull(jobs::lock(10));
        $lock->release();
        $other->release();
        $again = jobs::lock(10);
        $this->assertNotNull($again);
        $again->release();
    }

    public function test_deleted_course_takes_its_records(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $other = $gen->create_course();
        jobs::start($course->id, $other->id, 2, [], null);
        jobs::start($other->id, $course->id, 2, [], null);
        delete_course($course, false);
        $this->assertFalse($DB->record_exists('local_templateupdate_jobs', ['courseid' => $course->id]));
        $this->assertTrue($DB->record_exists('local_templateupdate_jobs', ['courseid' => $other->id]));
    }
}
