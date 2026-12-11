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

namespace local_templateupdate\task;

use local_templateupdate\local\jobs;

/**
 * Runs one queued import from another course.
 *
 * @package    local_templateupdate
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class import_items extends \core\task\adhoc_task {

    /**
     * Name shown in the task logs.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task_importitems', 'local_templateupdate');
    }

    /**
     * Run the import, or put it back in the queue while another import into the same course runs.
     */
    public function execute() {
        $jobid = (int) $this->get_custom_data()->jobid;
        if (!jobs::run($jobid)) {
            mtrace("Another import into the same course is running; job $jobid will run in a minute.");
            $retry = new self();
            $retry->set_custom_data(['jobid' => $jobid]);
            $retry->set_userid($this->get_userid());
            $retry->set_next_run_time(time() + MINSECS);
            \core\task\manager::queue_adhoc_task($retry);
        }
    }
}
