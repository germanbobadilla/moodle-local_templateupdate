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

use local_templateupdate\local\comparer;
use local_templateupdate\local\importer;

/**
 * Tests for the importer: backup and restore of single items, where they go, and sections.
 *
 * @package    local_templateupdate
 * @category   test
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_templateupdate\local\importer
 */
final class importer_test extends \advanced_testcase {

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('coursebinenable', 1, 'tool_recyclebin');
    }

    /**
     * A page.
     *
     * @param \stdClass $course
     * @param string $name
     * @param int $section
     * @param string|null $content Defaults to one made from the name.
     * @return \stdClass
     */
    protected function page(\stdClass $course, string $name, int $section = 1, ?string $content = null): \stdClass {
        return $this->getDataGenerator()->create_module('page', [
            'course' => $course->id, 'name' => $name, 'section' => $section,
            'content' => $content ?? "<p>$name</p>", 'intro' => 'Intro', 'introformat' => FORMAT_HTML,
        ]);
    }

    /**
     * The names in a section of a course, in order.
     *
     * @param int $courseid
     * @param int $sectionnum
     * @return string[]
     */
    protected function names(int $courseid, int $sectionnum): array {
        rebuild_course_cache($courseid, true);
        $modinfo = get_fast_modinfo($courseid);
        return array_map(fn($cmid) => $modinfo->get_cm($cmid)->name, $modinfo->sections[$sectionnum] ?? []);
    }

    /**
     * Import every ticked row as index.php does: sections first, then items in course order.
     *
     * @param int $sourceid
     * @param int $targetid
     * @param callable|null $tick Row => bool, default every importable row.
     * @return \stdClass[] Results.
     */
    protected function import_all(int $sourceid, int $targetid, ?callable $tick = null): array {
        $comparison = comparer::compare($sourceid, $targetid, 70);
        $map = [];
        $order = [];
        foreach ($comparison->rows as $sid => $row) {
            if ($row->target) {
                $map[$sid] = $row->target->cmid;
            }
            $order[$row->source->sectionnum][] = $sid;
        }
        $importer = new importer($targetid, get_admin()->id);
        $results = [];
        foreach ($comparison->rows as $sid => $row) {
            if (!in_array($row->status, comparer::IMPORTABLE) || ($tick && !$tick($row))) {
                continue;
            }
            $siblings = $order[$row->source->sectionnum];
            $item = (object) [
                'cmid' => $sid,
                'section' => $row->source->sectionnum,
                'replace' => in_array($row->status, comparer::REPLACING) ? $row->target->cmid : null,
                'after' => array_reverse(array_slice($siblings, 0, array_search($sid, $siblings))),
            ];
            $results[] = $importer->import_item($item, $map);
        }
        return $results;
    }

    public function test_missing_items_go_after_the_nearest_earlier_item(): void {
        $gen = $this->getDataGenerator();
        $source = $gen->create_course(['numsections' => 2]);
        $target = $gen->create_course(['numsections' => 2]);
        foreach (['A', 'B', 'C', 'D'] as $name) {
            $this->page($source, $name);
        }
        $this->page($target, 'Z');
        $this->page($target, 'B');
        $this->page($target, 'D');

        $results = $this->import_all($source->id, $target->id);

        $this->assertCount(2, $results);
        $this->assertSame('added', $results[0]->action);
        // A has nothing before it: top of the section. C goes right after B.
        $this->assertSame(['A', 'Z', 'B', 'C', 'D'], $this->names($target->id, 1));
    }

    public function test_round_trip_leaves_courses_the_same(): void {
        $gen = $this->getDataGenerator();
        $source = $gen->create_course(['numsections' => 3]);
        $target = $gen->create_course(['numsections' => 3]);
        $this->page($source, 'Page');
        $gen->create_module('label', ['course' => $source->id, 'section' => 1, 'intro' => '<p>A label</p>']);
        $gen->create_module('url', ['course' => $source->id, 'section' => 1, 'name' => 'Link',
            'externalurl' => 'https://example.com/', 'intro' => 'U']);
        $gen->create_module('assign', ['course' => $source->id, 'section' => 2, 'name' => 'Essay', 'intro' => 'Write',
            'duedate' => time() + WEEKSECS]);
        $gen->create_module('forum', ['course' => $source->id, 'section' => 2, 'name' => 'Talk', 'intro' => 'F']);
        $book = $gen->create_module('book', ['course' => $source->id, 'section' => 3, 'name' => 'Book', 'intro' => 'B']);
        $gen->get_plugin_generator('mod_book')->create_chapter(['bookid' => $book->id, 'title' => 'One', 'content' => 'x']);
        $resource = $gen->create_module('resource', ['course' => $source->id, 'section' => 3, 'name' => 'File',
            'intro' => 'R']);
        // Settings the fingerprint used to miss: they must come through a restore unchanged.
        $gen->create_module('choice', ['course' => $source->id, 'section' => 3, 'name' => 'Pick', 'intro' => 'C',
            'allowupdate' => 1]);
        $gen->create_module('lesson', ['course' => $source->id, 'section' => 3, 'name' => 'Lesson', 'intro' => 'L',
            'timelimit' => 600, 'nextpagedefault' => -1]);

        $results = $this->import_all($source->id, $target->id);
        $this->assertCount(9, $results);

        $c = comparer::compare($source->id, $target->id, 70);
        $statuses = array_map(fn($r) => $r->source->modname . ':' . $r->status, array_values($c->rows));
        $this->assertSame(array_fill(0, 9, 'same'), array_map(fn($s) => explode(':', $s)[1], $statuses),
            implode(', ', $statuses));
    }

    public function test_quiz_round_trip(): void {
        $gen = $this->getDataGenerator();
        $source = $gen->create_course(['numsections' => 1]);
        $target = $gen->create_course(['numsections' => 1]);
        $quiz = $gen->create_module('quiz', ['course' => $source->id, 'section' => 1, 'name' => 'Quiz', 'intro' => 'Q']);
        $qgen = $gen->get_plugin_generator('core_question');
        $cat = $qgen->create_question_category(['contextid' => \context_course::instance($source->id)->id]);
        $q = $qgen->create_question('truefalse', null, ['category' => $cat->id, 'name' => 'TF']);
        quiz_add_quiz_question($q->id, $quiz);
        // As the quiz editor does; quiz_add_quiz_question() leaves the total alone.
        \mod_quiz\quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();

        $results = $this->import_all($source->id, $target->id);
        $this->assertCount(1, $results);
        $c = comparer::compare($source->id, $target->id, 70);
        $this->assertSame(comparer::SAME, $c->rows[$quiz->cmid]->status);
    }

    public function test_replace_takes_the_place_of_the_old_item_which_goes_to_the_bin(): void {
        $gen = $this->getDataGenerator();
        $source = $gen->create_course(['numsections' => 1]);
        $target = $gen->create_course(['numsections' => 1]);
        $this->page($source, 'First');
        $s = $this->page($source, 'Notes', 1, '<p>new</p>');
        $this->page($target, 'First');
        $old = $this->page($target, 'Notes', 1, '<p>old</p>');
        $this->page($target, 'Last');

        $results = $this->import_all($source->id, $target->id);

        $this->assertSame('replaced', $results[0]->action);
        $this->assertSame(['First', 'Notes', 'Last'], $this->names($target->id, 1));
        $this->assertFalse(get_coursemodule_from_id('', $old->cmid));
        $bin = new \tool_recyclebin\course_bin($target->id);
        $this->assertCount(1, $bin->get_items());
        $c = comparer::compare($source->id, $target->id, 70);
        $this->assertSame(comparer::SAME, $c->rows[$s->cmid]->status);
    }

    public function test_replace_refused_without_recycle_bin(): void {
        set_config('coursebinenable', 0, 'tool_recyclebin');
        $gen = $this->getDataGenerator();
        $source = $gen->create_course();
        $target = $gen->create_course();
        $s = $this->page($source, 'Notes', 1, '<p>new</p>');
        $t = $this->page($target, 'Notes', 1, '<p>old</p>');
        $map = [];
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error_recyclebin', 'local_templateupdate'));
        (new importer($target->id, get_admin()->id))->import_item(
            (object) ['cmid' => $s->cmid, 'section' => 1, 'replace' => $t->cmid, 'after' => []], $map);
    }

    public function test_replace_of_an_item_that_is_gone(): void {
        $gen = $this->getDataGenerator();
        $source = $gen->create_course();
        $target = $gen->create_course();
        $s = $this->page($source, 'Notes');
        $t = $this->page($target, 'Notes');
        course_delete_module($t->cmid);
        $map = [];
        $this->expectExceptionMessage(get_string('error_replacegone', 'local_templateupdate'));
        (new importer($target->id, get_admin()->id))->import_item(
            (object) ['cmid' => $s->cmid, 'section' => 1, 'replace' => $t->cmid, 'after' => []], $map);
    }

    public function test_replace_cannot_target_another_courses_item(): void {
        $gen = $this->getDataGenerator();
        $source = $gen->create_course();
        $target = $gen->create_course();
        $other = $gen->create_course();
        $s = $this->page($source, 'Notes');
        $o = $this->page($other, 'Notes');
        $map = [];
        $this->expectExceptionMessage(get_string('error_replacegone', 'local_templateupdate'));
        (new importer($target->id, get_admin()->id))->import_item(
            (object) ['cmid' => $s->cmid, 'section' => 1, 'replace' => $o->cmid, 'after' => []], $map);
    }

    public function test_import_section_with_name_summary_and_files(): void {
        global $DB;
        $gen = $this->getDataGenerator();
        $source = $gen->create_course(['numsections' => 2, 'format' => 'topics']);
        $target = $gen->create_course(['numsections' => 1, 'format' => 'topics']);
        $section = $DB->get_record('course_sections', ['course' => $source->id, 'section' => 2]);
        $DB->update_record('course_sections', (object) ['id' => $section->id, 'name' => 'Unit 2',
            'summary' => '<img src="@@PLUGINFILE@@/pic.png">', 'summaryformat' => FORMAT_HTML]);
        get_file_storage()->create_file_from_string(['contextid' => \context_course::instance($source->id)->id,
            'component' => 'course', 'filearea' => 'section', 'itemid' => $section->id, 'filepath' => '/',
            'filename' => 'pic.png'], 'png');
        rebuild_course_cache($source->id, true);

        $importer = new importer($target->id, get_admin()->id);
        $result = $importer->import_section(2, $source->id);

        $this->assertSame('sectionadded', $result->action);
        $this->assertSame('Unit 2', $result->name);
        $new = $DB->get_record('course_sections', ['course' => $target->id, 'section' => 2]);
        $this->assertSame('<img src="@@PLUGINFILE@@/pic.png">', $new->summary);
        $files = get_file_storage()->get_area_files(\context_course::instance($target->id)->id, 'course', 'section',
            $new->id, 'id', false);
        $this->assertSame(['pic.png'], array_values(array_map(fn($f) => $f->get_filename(), $files)));

        $this->expectExceptionMessage(get_string('error_sectionexists', 'local_templateupdate'));
        $importer->import_section(2, $source->id);
    }

    public function test_rename_section(): void {
        global $DB;
        $gen = $this->getDataGenerator();
        $source = $gen->create_course(['numsections' => 1, 'format' => 'topics']);
        $target = $gen->create_course(['numsections' => 1, 'format' => 'topics']);
        $DB->set_field('course_sections', 'name', 'Getting started', ['course' => $source->id, 'section' => 1]);
        $DB->set_field('course_sections', 'name', 'Old', ['course' => $target->id, 'section' => 1]);
        rebuild_course_cache($source->id, true);
        rebuild_course_cache($target->id, true);

        $result = (new importer($target->id, get_admin()->id))->rename_section(1, $source->id);

        $this->assertSame('sectionrenamed', $result->action);
        $this->assertSame('Getting started', $result->name);
        $this->assertSame(comparer::SAME, comparer::compare($source->id, $target->id, 70)->sections[1]->status);
    }

    /**
     * Sections are numbered without gaps. An item in a section several numbers past this
     * course's last one should not leave a gap behind it.
     */
    public function test_item_in_a_far_section_leaves_no_gap(): void {
        global $DB;
        $gen = $this->getDataGenerator();
        $source = $gen->create_course(['numsections' => 5, 'format' => 'topics']);
        $target = $gen->create_course(['numsections' => 2, 'format' => 'topics']);
        $this->page($source, 'Far', 5);

        $this->import_all($source->id, $target->id);

        $nums = $DB->get_fieldset_select('course_sections', 'section', 'course = ? ORDER BY section', [$target->id]);
        $this->assertSame(['0', '1', '2', '3', '4', '5'], array_map('strval', $nums));
        $this->assertSame(['Far'], $this->names($target->id, 5));
    }

    /**
     * In a weeks course an unnamed section's name comes from its dates. Renaming a named section
     * here after it leaves it unnamed, which settles it, whatever this course's format calls it.
     */
    public function test_rename_settles_unnamed_sections_across_formats(): void {
        global $DB;
        $gen = $this->getDataGenerator();
        $source = $gen->create_course(['numsections' => 1, 'format' => 'weeks']);
        $target = $gen->create_course(['numsections' => 1, 'format' => 'topics']);
        $DB->set_field('course_sections', 'name', 'Old name', ['course' => $target->id, 'section' => 1]);
        rebuild_course_cache($target->id, true);
        $this->assertSame(comparer::RENAMED, comparer::compare($source->id, $target->id, 70)->sections[1]->status);

        (new importer($target->id, get_admin()->id))->rename_section(1, $source->id);

        $this->assertSame(comparer::SAME, comparer::compare($source->id, $target->id, 70)->sections[1]->status);
    }
}
