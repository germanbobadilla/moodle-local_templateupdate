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

namespace local_templateupdate\local;

use local_templateupdate\task\import_items;

/**
 * Imports run in the background: queued from the comparison page, run by an ad hoc task, listed
 * on the comparison page with their results, and notified to whoever started them.
 *
 * @package    local_templateupdate
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class jobs {

    /** Statuses. */
    public const QUEUED = 'queued';
    /** @var string */
    public const RUNNING = 'running';
    /** @var string */
    public const DONE = 'done';
    /** @var string */
    public const FAILED = 'failed';

    /** @var string The table. */
    protected const TABLE = 'local_templateupdate_jobs';

    /**
     * Queue an import.
     *
     * @param int $courseid This course, where content goes.
     * @param int $sourcecourseid The other course.
     * @param int $userid Who imports.
     * @param \stdClass[] $items As importer::import_item() takes them, in the other course's order.
     * @param array $map The other course's cmid => this course's cmid, for the items both have.
     * @param int|null $runasid Run backup and restore as this user instead.
     * @return \stdClass The job, with its id.
     */
    public static function queue(int $courseid, int $sourcecourseid, int $userid, array $items, array $map,
            ?int $runasid = null): \stdClass {
        global $DB;
        $job = (object) [
            'courseid' => $courseid,
            'sourcecourseid' => $sourcecourseid,
            'userid' => $userid,
            'runasid' => $runasid,
            'items' => json_encode(['items' => array_values($items), 'map' => $map]),
            'status' => self::QUEUED,
            'timecreated' => time(),
        ];
        $job->id = $DB->insert_record(self::TABLE, $job);

        $task = new import_items();
        $task->set_custom_data(['jobid' => $job->id]);
        $task->set_userid($runasid ?: $userid);
        \core\task\manager::queue_adhoc_task($task);
        return $job;
    }

    /**
     * Run a queued import. Called by the background task.
     *
     * @param int $jobid
     * @return bool False when another import into the same course is running; try again later.
     */
    public static function run(int $jobid): bool {
        global $DB;
        $job = $DB->get_record(self::TABLE, ['id' => $jobid]);
        if (!$job || $job->status !== self::QUEUED) {
            return true;
        }
        // One import per course at a time, so items are placed against a course that holds still.
        $lock = \core\lock\lock_config::get_lock_factory('local_templateupdate')->get_lock('course' . $job->courseid, 5);
        if (!$lock) {
            return false;
        }
        try {
            $job->status = self::RUNNING;
            $job->timestarted = time();
            $DB->update_record(self::TABLE, (object) [
                'id' => $job->id, 'status' => $job->status, 'timestarted' => $job->timestarted,
            ]);

            $data = json_decode($job->items);
            $map = (array) ($data->map ?? []);
            $results = [];
            try {
                $importer = new importer($job->courseid, $job->runasid ?: $job->userid);
                foreach ($data->items as $item) {
                    try {
                        $results[] = $importer->import_item($item, $map);
                    } catch (\Throwable $e) {
                        $results[] = (object) ['name' => self::source_name((int) $item->cmid), 'error' => $e->getMessage()];
                    }
                }
            } catch (\Throwable $e) {
                // This course is gone, or similar: nothing was imported.
                $results[] = (object) ['name' => '', 'error' => $e->getMessage()];
            }

            $done = array_filter($results, fn($r) => !isset($r->error));
            $job->status = $done ? self::DONE : self::FAILED;
            $job->results = json_encode($results);
            $job->timefinished = time();
            $DB->update_record(self::TABLE, $job);
        } finally {
            $lock->release();
        }
        self::notify($job, $results);
        return true;
    }

    /**
     * The latest imports into a course.
     *
     * @param int $courseid
     * @param int $limit
     * @return \stdClass[]
     */
    public static function for_course(int $courseid, int $limit = 10): array {
        global $DB;
        return $DB->get_records(self::TABLE, ['courseid' => $courseid], 'timecreated DESC, id DESC', '*', 0, $limit);
    }

    /**
     * Tell whoever started the import that it finished, with a link to the results.
     *
     * @param \stdClass $job
     * @param \stdClass[] $results
     */
    protected static function notify(\stdClass $job, array $results): void {
        global $DB;
        $user = \core_user::get_user($job->userid);
        $course = $DB->get_record('course', ['id' => $job->courseid], 'id, fullname, shortname');
        if (!$user || !$course) {
            return;
        }
        $url = new \moodle_url('/local/templateupdate/index.php', ['id' => $course->id, 'source' => $job->sourcecourseid]);
        $ok = count(array_filter($results, fn($r) => !isset($r->error)));
        $a = (object) [
            'course' => format_string($course->fullname),
            'items' => $ok,
            'failed' => count($results) - $ok,
            'url' => $url->out(false),
        ];
        $message = new \core\message\message();
        $message->component = 'local_templateupdate';
        $message->name = 'importfinished';
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $user;
        $message->subject = get_string('message_subject', 'local_templateupdate', $a);
        $message->fullmessage = get_string('message_body', 'local_templateupdate', $a);
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = '';
        $message->smallmessage = $message->subject;
        $message->notification = 1;
        $message->contexturl = $url->out(false);
        $message->contexturlname = get_string('pluginname', 'local_templateupdate');
        $message->courseid = $course->id;
        message_send($message);
    }

    /**
     * The name of an item of the other course, for a result.
     *
     * @param int $cmid
     * @return string
     */
    protected static function source_name(int $cmid): string {
        global $DB;
        $cm = $DB->get_record_sql(
            "SELECT cm.instance, m.name AS modname FROM {course_modules} cm JOIN {modules} m ON m.id = cm.module WHERE cm.id = ?",
            [$cmid]);
        $name = $cm ? $DB->get_field($cm->modname, 'name', ['id' => $cm->instance]) : false;
        return $name !== false ? format_string($name) : (string) $cmid;
    }
}
