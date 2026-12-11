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

namespace local_templateupdate\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use local_templateupdate\local\jobs;

/**
 * Tests for the privacy provider.
 *
 * @package    local_templateupdate
 * @category   test
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_templateupdate\privacy\provider
 */
final class provider_test extends provider_testcase {

    /** @var \stdClass[] */
    protected $courses;
    /** @var \stdClass[] */
    protected $users;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $this->courses = [$gen->create_course(), $gen->create_course(), $gen->create_course()];
        $this->users = [$gen->create_user(), $gen->create_user()];
        [$c1, $c2, $c3] = $this->courses;
        [$u1, $u2] = $this->users;
        jobs::start($c1->id, $c3->id, $u1->id, [], null);
        jobs::start($c2->id, $c3->id, $u1->id, [], null);
        jobs::start($c1->id, $c3->id, $u2->id, [], null);
    }

    /**
     * The records left, as courseid:userid.
     *
     * @return string[]
     */
    protected function left(): array {
        global $DB;
        $out = array_map(fn($j) => "$j->courseid:$j->userid", $DB->get_records('local_templateupdate_jobs'));
        sort($out);
        return array_values($out);
    }

    public function test_contexts_and_users(): void {
        [$c1, $c2] = $this->courses;
        [$u1, $u2] = $this->users;
        $ids = provider::get_contexts_for_userid($u1->id)->get_contextids();
        sort($ids);
        $expected = [\context_course::instance($c1->id)->id, \context_course::instance($c2->id)->id];
        sort($expected);
        $this->assertEquals($expected, $ids);

        $userlist = new userlist(\context_course::instance($c1->id), 'local_templateupdate');
        provider::get_users_in_context($userlist);
        $userids = $userlist->get_userids();
        sort($userids);
        $this->assertEquals([$u1->id, $u2->id], $userids);
    }

    public function test_export(): void {
        [$c1] = $this->courses;
        [$u1] = $this->users;
        $context = \context_course::instance($c1->id);
        provider::export_user_data(new approved_contextlist($u1, 'local_templateupdate', [$context->id]));
        $data = writer::with_context($context)->get_data([get_string('pluginname', 'local_templateupdate')]);
        $this->assertCount(1, $data->imports);
        $this->assertEquals($this->courses[2]->id, $data->imports[0]->sourcecourseid);
    }

    public function test_delete(): void {
        [$c1, $c2] = $this->courses;
        [$u1, $u2] = $this->users;

        provider::delete_data_for_user(new approved_contextlist($u1, 'local_templateupdate',
            [\context_course::instance($c2->id)->id]));
        $this->assertSame(["$c1->id:$u1->id", "$c1->id:$u2->id"], $this->left());

        provider::delete_data_for_users(new approved_userlist(\context_course::instance($c1->id), 'local_templateupdate',
            [$u2->id]));
        $this->assertSame(["$c1->id:$u1->id"], $this->left());

        provider::delete_data_for_all_users_in_context(\context_course::instance($c1->id));
        $this->assertSame([], $this->left());
    }
}
