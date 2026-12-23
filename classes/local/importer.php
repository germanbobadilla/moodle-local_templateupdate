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
 * Imports items from another course into this one, with Moodle's backup and restore.
 *
 * A new item goes into the section with the same number, after the nearest item before it in the
 * other course that this course has too (or at the top of the section); a missing section is
 * created first, with its name. An item that replaces one of this course's takes its place, and
 * the old one is deleted into the course recycle bin. Quizzes go through Quiz import when it is
 * installed, so they bring only the questions they use and reuse the ones already here.
 *
 * @package    local_templateupdate
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class importer {

    /** @var \stdClass The course content goes into. */
    protected $course;

    /** @var int Who backup and restore run as. */
    protected $userid;

    /**
     * Set up an import into one course.
     *
     * @param int $courseid
     * @param int $userid Who backup and restore run as.
     */
    public function __construct(int $courseid, int $userid) {
        $this->course = get_course($courseid);
        $this->userid = $userid;
    }

    /**
     * Import one item.
     *
     * @param \stdClass $item cmid (in the other course), section (its section number there),
     *     replace (cmid here to replace, or null), after (cmids of the items before it in its
     *     section there, nearest first)
     * @param array $map Other course's cmid => this course's cmid, for the items both have. The
     *     imported item is added, so later items can go after it.
     * @return \stdClass name, modname, action (added or replaced), cmid, warnings
     */
    public function import_item(\stdClass $item, array &$map): \stdClass {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');

        $sourcecm = get_coursemodule_from_id('', $item->cmid, 0, false, MUST_EXIST);
        $warnings = [];
        $replace = null;
        if (!empty($item->replace)) {
            $replace = get_coursemodule_from_id('', $item->replace, $this->course->id, false, IGNORE_MISSING);
            if (!$replace) {
                throw new \moodle_exception('error_replacegone', 'local_templateupdate');
            }
            if (!self::recycle_bin_on()) {
                throw new \moodle_exception('error_recyclebin', 'local_templateupdate');
            }
        }

        // Where it goes: in place of the item it replaces, or after the nearest item before it.
        if ($replace) {
            $sectionnum = (int) $DB->get_field('course_sections', 'section', ['id' => $replace->section]);
            $before = (int) $replace->id;
        } else {
            $sectionnum = (int) $item->section;
            $this->ensure_section($sectionnum, (int) $sourcecm->course);
            $before = $this->next_after($sectionnum, $item->after ?? [], $map);
        }

        $newcmid = $this->copy($sourcecm, $warnings);
        $oldgrades = $replace ? $this->grade_items($replace->modname, (int) $replace->instance) : [];
        try {
            $this->place($newcmid, $sectionnum, $before);
            if ($replace) {
                // Into the recycle bin (checked above), where it can be restored from.
                course_delete_module($replace->id);
            }
        } catch (\Throwable $e) {
            // Don't leave a copy out of place, or next to the item it was to replace: the item counts
            // as not imported. But keep it when the old one is already gone.
            if (!$replace || $DB->record_exists($replace->modname, ['id' => $replace->instance])) {
                course_delete_module($newcmid);
            }
            throw $e;
        }
        $map[(int) $item->cmid] = $newcmid;

        if ($replace) {
            $this->move_dependencies((int) $replace->id, $newcmid, $oldgrades);
        }
        if (self::has_lost_condition(json_decode((string) $DB->get_field('course_modules', 'availability', ['id' => $newcmid])))) {
            $warnings[] = get_string('warning_availability', 'local_templateupdate');
        }
        return (object) [
            'name' => format_string($DB->get_field($sourcecm->modname, 'name', ['id' => $sourcecm->instance])),
            'modname' => $sourcecm->modname,
            'action' => $replace ? 'replaced' : 'added',
            'cmid' => $newcmid,
            'warnings' => $warnings,
        ];
    }

    /**
     * Whether deleted activities go to the course recycle bin, so a replaced item can be restored.
     * The bin keeps nothing, without saying so, when automated backups leave activities out.
     *
     * @return bool
     */
    public static function recycle_bin_on(): bool {
        return class_exists('\tool_recyclebin\course_bin') && \tool_recyclebin\course_bin::is_enabled()
            && get_config('backup', 'backup_auto_activities') !== '0';
    }

    /**
     * An activity's grade items in this course.
     *
     * @param string $modname
     * @param int $instance
     * @return array itemnumber => grade item id
     */
    protected function grade_items(string $modname, int $instance): array {
        global $DB;
        return $DB->get_records_menu('grade_items', ['courseid' => $this->course->id, 'itemtype' => 'mod',
            'itemmodule' => $modname, 'iteminstance' => $instance], '', 'itemnumber, id');
    }

    /**
     * Point this course's access restrictions that depend on a replaced item to the new one. Left as
     * they are, they could never be met, and students would be locked out.
     *
     * @param int $oldcmid
     * @param int $newcmid
     * @param array $oldgrades The replaced item's grade items, from grade_items().
     */
    protected function move_dependencies(int $oldcmid, int $newcmid, array $oldgrades): void {
        $this->modinfo();
        \core_availability\info::update_dependency_id_across_course($this->course->id, 'course_modules', $oldcmid, $newcmid);
        $new = get_coursemodule_from_id('', $newcmid, $this->course->id, false, MUST_EXIST);
        foreach ($this->grade_items($new->modname, (int) $new->instance) as $number => $id) {
            if (isset($oldgrades[$number])) {
                \core_availability\info::update_dependency_id_across_course($this->course->id, 'grade_items',
                    (int) $oldgrades[$number], (int) $id);
            }
        }
    }

    /**
     * Whether access restrictions depend on an activity or grade that didn't come along: restore
     * sets those to 0, and nobody can meet them.
     *
     * @param \stdClass|null $node Restrictions, or one of them.
     * @return bool
     */
    protected static function has_lost_condition(?\stdClass $node): bool {
        if (!$node) {
            return false;
        }
        foreach ($node->c ?? [] as $child) {
            if (self::has_lost_condition($child)) {
                return true;
            }
        }
        $type = $node->type ?? '';
        return ($type === 'completion' && ($node->cm ?? null) === 0) || ($type === 'grade' && ($node->id ?? null) === 0);
    }

    /**
     * Copy an item into this course: a quiz through Quiz import when it is installed, anything
     * else with Moodle's backup and restore, without user data.
     *
     * @param \stdClass $sourcecm
     * @param string[] $warnings
     * @return int The new course module id.
     */
    protected function copy(\stdClass $sourcecm, array &$warnings): int {
        global $CFG;
        if ($sourcecm->modname === 'quiz' && class_exists('\local_quizimport\local\importer')) {
            $importer = new \local_quizimport\local\importer($this->course->id, $this->userid,
                \local_quizimport\local\importer::MODE_EXACT);
            $result = $importer->import_quiz((int) $sourcecm->id);
            $warnings = array_merge($warnings, $result->warnings ?? []);
            return (int) $result->cmid;
        }

        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        require_once($CFG->libdir . '/filelib.php');

        $contextid = \context_module::instance($sourcecm->id)->id;
        $bc = new \backup_controller(\backup::TYPE_1ACTIVITY, $sourcecm->id, \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO, \backup::MODE_IMPORT, $this->userid);
        $backupid = $bc->get_backupid();
        $basepath = $bc->get_plan()->get_basepath();
        $bc->execute_plan();
        $bc->destroy();

        $rc = new \restore_controller($backupid, $this->course->id, \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT, $this->userid, \backup::TARGET_CURRENT_ADDING);
        $newcmid = 0;
        try {
            if (!$rc->execute_precheck()) {
                $results = $rc->get_precheck_results();
                if (!empty($results['errors'])) {
                    throw new \moodle_exception('error_restore', 'local_templateupdate', '', implode(' ', $results['errors']));
                }
                $warnings = array_merge($warnings, $results['warnings'] ?? []);
            }
            $rc->execute_plan();
            foreach ($rc->get_plan()->get_tasks() as $task) {
                if ($task instanceof \restore_activity_task && $task->get_old_contextid() == $contextid) {
                    $newcmid = (int) $task->get_moduleid();
                }
            }
        } finally {
            $rc->destroy();
            if (empty($CFG->keeptempdirectoriesonbackup)) {
                fulldelete($basepath);
            }
        }
        if (!$newcmid) {
            throw new \moodle_exception('error_restore', 'local_templateupdate', '', '');
        }
        return $newcmid;
    }

    /**
     * Create a section this course doesn't have yet, as in the other course.
     *
     * @param int $sectionnum
     * @param int $sourcecourseid
     * @return \stdClass type (section), name, action (sectionadded), courseid, section
     */
    public function import_section(int $sectionnum, int $sourcecourseid): \stdClass {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        if ($this->section($this->course->id, $sectionnum)) {
            throw new \moodle_exception('error_sectionexists', 'local_templateupdate');
        }
        $this->ensure_section($sectionnum, $sourcecourseid);
        return $this->section_result($sectionnum, 'sectionadded');
    }

    /**
     * Give a section of this course the other course's name for it.
     *
     * @param int $sectionnum
     * @param int $sourcecourseid
     * @return \stdClass As import_section(), with action sectionrenamed.
     */
    public function rename_section(int $sectionnum, int $sourcecourseid): \stdClass {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        $source = $this->section($sourcecourseid, $sectionnum, MUST_EXIST);
        $section = $this->section($this->course->id, $sectionnum, MUST_EXIST);
        course_update_section($this->course, $section, ['name' => $source->name]);
        return $this->section_result($sectionnum, 'sectionrenamed');
    }

    /**
     * A section by its number. Not a subsection's: those are numbered after the course's own, and
     * make way when one with their number is created.
     *
     * @param int $courseid
     * @param int $sectionnum
     * @param int $strictness
     * @return \stdClass|false
     */
    protected function section(int $courseid, int $sectionnum, int $strictness = IGNORE_MISSING) {
        global $DB;
        return $DB->get_record('course_sections', ['course' => $courseid, 'section' => $sectionnum, 'component' => null],
            '*', $strictness);
    }

    /**
     * A section's result, with its name as it now shows.
     *
     * @param int $sectionnum
     * @param string $action
     * @return \stdClass
     */
    protected function section_result(int $sectionnum, string $action): \stdClass {
        $section = $this->modinfo()->get_section_info($sectionnum);
        return (object) [
            'type' => 'section',
            'name' => get_section_name($this->course, $section),
            'action' => $action,
            'courseid' => (int) $this->course->id,
            'section' => $sectionnum,
        ];
    }

    /**
     * Create a section this course doesn't have yet, with the other course's name, description
     * and the description's files.
     *
     * @param int $sectionnum
     * @param int $sourcecourseid
     */
    protected function ensure_section(int $sectionnum, int $sourcecourseid): void {
        if ($this->section($this->course->id, $sectionnum)) {
            return;
        }
        // From the course as it is now: this import may have added subsections.
        $this->modinfo();
        course_create_sections_if_missing($this->course->id, $sectionnum);
        $source = $this->section($sourcecourseid, $sectionnum);
        if (!$source) {
            return;
        }
        $section = $this->section($this->course->id, $sectionnum, MUST_EXIST);

        // The description's files (images and the like) come along, under the new section.
        $fs = get_file_storage();
        $targetcontext = \context_course::instance($this->course->id);
        foreach ($fs->get_area_files(\context_course::instance($sourcecourseid)->id, 'course', 'section', $source->id,
                'id', false) as $file) {
            $fs->create_file_from_storedfile(['contextid' => $targetcontext->id, 'itemid' => $section->id], $file);
        }
        course_update_section($this->course, $section, [
            'name' => $source->name,
            'summary' => $source->summary,
            'summaryformat' => $source->summaryformat,
        ]);
    }

    /**
     * The item a new one goes before: the one following the nearest earlier item that this
     * course has too, or the first in the section when there is none.
     *
     * @param int $sectionnum
     * @param int[] $after The other course's cmids before the item, nearest first.
     * @param array $map Other course's cmid => this course's cmid.
     * @return int Course module id to go before, 0 for the end of the section.
     */
    protected function next_after(int $sectionnum, array $after, array $map): int {
        $modinfo = $this->modinfo();
        $sequence = array_values($modinfo->sections[$sectionnum] ?? []);
        foreach ($after as $sourcecmid) {
            $here = $map[(int) $sourcecmid] ?? null;
            $index = $here ? array_search($here, $sequence) : false;
            if ($index !== false) {
                return (int) ($sequence[$index + 1] ?? 0);
            }
        }
        return (int) ($sequence[0] ?? 0);
    }

    /**
     * This course's activities as they are now, after the changes this import made.
     *
     * @return \course_modinfo
     */
    protected function modinfo(): \course_modinfo {
        rebuild_course_cache($this->course->id, true);
        return get_fast_modinfo($this->course->id);
    }

    /**
     * Move a course module into a section, before another one (or at the end).
     *
     * @param int $cmid
     * @param int $sectionnum
     * @param int $before Course module id, 0 for the end.
     */
    protected function place(int $cmid, int $sectionnum, int $before): void {
        $cm = get_coursemodule_from_id('', $cmid, $this->course->id, false, MUST_EXIST);
        $section = $this->section($this->course->id, $sectionnum, MUST_EXIST);
        moveto_module($cm, $section, $before ? (object) ['id' => $before] : null);
    }
}
