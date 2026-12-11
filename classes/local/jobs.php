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

/**
 * The record of each import, for the Report tab. Imports run while the teacher watches; each item's
 * result is saved as soon as it is done, so an import cut short still shows what it did.
 *
 * @package    local_templateupdate
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class jobs {

    /** Statuses. */
    public const RUNNING = 'running';
    /** @var string */
    public const DONE = 'done';
    /** @var string */
    public const FAILED = 'failed';

    /** An import still running after this long was cut short (the page was stopped). */
    public const INTERRUPTED_AFTER = HOURSECS;

    /** @var string The table. */
    protected const TABLE = 'local_templateupdate_jobs';

    /**
     * Only one import into a course at a time, so items are placed against a course that holds
     * still.
     *
     * @param int $courseid
     * @return \core\lock\lock|null Null when another import into the course is running.
     */
    public static function lock(int $courseid): ?\core\lock\lock {
        $lock = \core\lock\lock_config::get_lock_factory('local_templateupdate')->get_lock('course' . $courseid, 5);
        return $lock ?: null;
    }

    /**
     * Record that an import started.
     *
     * @param int $courseid This course, where content goes.
     * @param int $sourcecourseid The other course.
     * @param int $userid Who imports.
     * @param \stdClass[] $items As importer::import_item() takes them.
     * @param int|null $runasid Backup and restore run as this user instead.
     * @return \stdClass The job, with its id.
     */
    public static function start(int $courseid, int $sourcecourseid, int $userid, array $items, ?int $runasid): \stdClass {
        global $DB;
        $now = time();
        $job = (object) [
            'courseid' => $courseid,
            'sourcecourseid' => $sourcecourseid,
            'userid' => $userid,
            'runasid' => $runasid,
            'items' => json_encode(array_values($items)),
            'status' => self::RUNNING,
            'results' => json_encode([]),
            'timecreated' => $now,
            'timestarted' => $now,
        ];
        $job->id = $DB->insert_record(self::TABLE, $job);
        return $job;
    }

    /**
     * Save the results so far.
     *
     * @param \stdClass $job
     * @param \stdClass[] $results
     */
    public static function record(\stdClass $job, array $results): void {
        global $DB;
        $DB->set_field(self::TABLE, 'results', json_encode($results), ['id' => $job->id]);
    }

    /**
     * Record that an import finished: done when at least one item came, failed otherwise.
     *
     * @param \stdClass $job
     * @param \stdClass[] $results
     */
    public static function finish(\stdClass $job, array $results): void {
        global $DB;
        $done = array_filter($results, fn($r) => !isset($r->error));
        $DB->update_record(self::TABLE, (object) [
            'id' => $job->id,
            'status' => $done ? self::DONE : self::FAILED,
            'results' => json_encode($results),
            'timefinished' => time(),
        ]);
    }

    /**
     * The latest imports into a course.
     *
     * @param int $courseid
     * @param int $limit
     * @return \stdClass[]
     */
    public static function for_course(int $courseid, int $limit = 50): array {
        global $DB;
        return $DB->get_records(self::TABLE, ['courseid' => $courseid], 'timecreated DESC, id DESC', '*', 0, $limit);
    }

    /**
     * Whether an import was cut short: still marked running long after it started.
     *
     * @param \stdClass $job
     * @return bool
     */
    public static function interrupted(\stdClass $job): bool {
        return $job->status === self::RUNNING && $job->timestarted < time() - self::INTERRUPTED_AFTER;
    }
}
