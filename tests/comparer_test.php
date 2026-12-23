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

/**
 * Tests for the comparer.
 *
 * @package    local_templateupdate
 * @category   test
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_templateupdate\local\comparer
 */
final class comparer_test extends \advanced_testcase {

    /**
     * Two empty courses with three sections each.
     *
     * @return \stdClass[] source, target
     */
    protected function courses(): array {
        $gen = $this->getDataGenerator();
        return [
            $gen->create_course(['numsections' => 3, 'format' => 'topics']),
            $gen->create_course(['numsections' => 3, 'format' => 'topics']),
        ];
    }

    /**
     * A page.
     *
     * @param \stdClass $course
     * @param string $name
     * @param int $section
     * @param string $content
     * @return \stdClass
     */
    protected function page(\stdClass $course, string $name, int $section = 1, string $content = '<p>Body</p>'): \stdClass {
        return $this->getDataGenerator()->create_module('page', [
            'course' => $course->id, 'name' => $name, 'section' => $section, 'content' => $content,
            'intro' => 'Intro', 'introformat' => FORMAT_HTML,
        ]);
    }

    /**
     * The row of a source item.
     *
     * @param \stdClass $comparison
     * @param \stdClass $cm Module record from the generator.
     * @return \stdClass
     */
    protected function row(\stdClass $comparison, \stdClass $cm): \stdClass {
        $this->assertArrayHasKey((int) $cm->cmid, $comparison->rows);
        return $comparison->rows[(int) $cm->cmid];
    }

    public function test_same_differs_missing_onlyhere(): void {
        $this->resetAfterTest();
        [$source, $target] = $this->courses();
        $same = $this->page($source, 'Same page');
        $this->page($target, 'Same page');
        $differs = $this->page($source, 'Changed page', 1, '<p>New text</p>');
        $this->page($target, 'Changed page', 1, '<p>Old text</p>');
        $missing = $this->page($source, 'New page', 2, '<p>Only there</p>');
        $this->page($target, 'Local page', 3, '<p>Only here</p>');

        $c = comparer::compare($source->id, $target->id, 70);

        $this->assertSame(comparer::SAME, $this->row($c, $same)->status);
        $this->assertSame(comparer::DIFFERS, $this->row($c, $differs)->status);
        $this->assertSame(comparer::MISSING, $this->row($c, $missing)->status);
        $this->assertNull($this->row($c, $missing)->target);
        $this->assertSame(1, $c->counts[comparer::SAME]);
        $this->assertSame(1, $c->counts[comparer::DIFFERS]);
        $this->assertSame(1, $c->counts[comparer::MISSING]);
        $this->assertSame(1, $c->counts[comparer::ONLYHERE]);
        $onlyhere = array_values(array_filter($c->sections[3]->rows, fn($r) => $r->status === comparer::ONLYHERE));
        $this->assertCount(1, $onlyhere);
        $this->assertSame('Local page', $onlyhere[0]->target->name);
    }

    public function test_names_compared_without_case_and_spacing(): void {
        $this->resetAfterTest();
        [$source, $target] = $this->courses();
        $s = $this->page($source, 'Week   ONE  reading');
        $this->page($target, 'week one reading');
        $c = comparer::compare($source->id, $target->id, 70);
        $this->assertSame(comparer::SAME, $this->row($c, $s)->status);
        $this->assertSame('week one reading', comparer::key("  Week \n ONE <b>reading</b> "));
    }

    public function test_same_name_in_another_section_matches(): void {
        $this->resetAfterTest();
        [$source, $target] = $this->courses();
        $s = $this->page($source, 'Moved page', 1);
        $this->page($target, 'Moved page', 3);
        $c = comparer::compare($source->id, $target->id, 70);
        $row = $this->row($c, $s);
        $this->assertSame(comparer::SAME, $row->status);
        $this->assertSame(3, $row->target->sectionnum);
    }

    public function test_same_section_preferred_for_duplicate_names(): void {
        $this->resetAfterTest();
        [$source, $target] = $this->courses();
        $s1 = $this->page($source, 'Discussion', 1);
        $s2 = $this->page($source, 'Discussion', 2);
        $t2 = $this->page($target, 'Discussion', 2);
        $t1 = $this->page($target, 'Discussion', 1);
        $c = comparer::compare($source->id, $target->id, 70);
        $this->assertSame((int) $t1->cmid, $this->row($c, $s1)->target->cmid);
        $this->assertSame((int) $t2->cmid, $this->row($c, $s2)->target->cmid);
    }

    public function test_renamed_by_content_and_by_similar_name(): void {
        $this->resetAfterTest();
        [$source, $target] = $this->courses();
        // Same content, very different name, same section.
        $bycontent = $this->page($source, 'Syllabus 2026', 1, '<p>Unique syllabus text</p>');
        $this->page($target, 'Course outline', 1, '<p>Unique syllabus text</p>');
        // Similar name in the same section, different content.
        $byname = $this->page($source, 'Reading list week 3', 3, '<p>A</p>');
        $this->page($target, 'Reading list week 03', 3, '<p>B</p>');

        $c = comparer::compare($source->id, $target->id, 70);

        $row = $this->row($c, $bycontent);
        $this->assertSame(comparer::RENAMED, $row->status);
        $this->assertTrue($row->identical);
        $this->assertSame('Course outline', $row->target->name);
        $row = $this->row($c, $byname);
        $this->assertSame(comparer::RENAMED, $row->status);
        $this->assertFalse($row->identical);
        $this->assertSame(0, $c->counts[comparer::ONLYHERE]);
    }

    public function test_same_content_in_another_section_is_not_a_rename(): void {
        $this->resetAfterTest();
        [$source, $target] = $this->courses();
        $s = $this->page($source, 'Syllabus 2026', 1, '<p>Unique syllabus text</p>');
        $this->page($target, 'Course outline', 2, '<p>Unique syllabus text</p>');
        $c = comparer::compare($source->id, $target->id, 70);
        $this->assertSame(comparer::MISSING, $this->row($c, $s)->status);
        $this->assertSame(1, $c->counts[comparer::ONLYHERE]);
    }

    public function test_similar_name_in_another_section_is_not_a_rename(): void {
        $this->resetAfterTest();
        [$source, $target] = $this->courses();
        $s = $this->page($source, 'Reading list week 3', 1, '<p>A</p>');
        $this->page($target, 'Reading list week 03', 2, '<p>B</p>');
        $c = comparer::compare($source->id, $target->id, 70);
        $this->assertSame(comparer::MISSING, $this->row($c, $s)->status);
    }

    public function test_similar_name_below_threshold_is_missing(): void {
        $this->resetAfterTest();
        [$source, $target] = $this->courses();
        $s = $this->page($source, 'Reading list', 1, '<p>A</p>');
        $this->page($target, 'Final exam', 1, '<p>B</p>');
        $c = comparer::compare($source->id, $target->id, 70);
        $this->assertSame(comparer::MISSING, $this->row($c, $s)->status);
        $this->assertSame(1, $c->counts[comparer::ONLYHERE]);
    }

    public function test_different_types_never_match(): void {
        $this->resetAfterTest();
        [$source, $target] = $this->courses();
        $s = $this->page($source, 'Resources');
        $this->getDataGenerator()->create_module('url', ['course' => $target->id, 'name' => 'Resources', 'section' => 1]);
        $c = comparer::compare($source->id, $target->id, 70);
        $this->assertSame(comparer::MISSING, $this->row($c, $s)->status);
    }

    public function test_fingerprint_ignores_ids_and_dates_but_sees_files(): void {
        $this->resetAfterTest();
        [$source, $target] = $this->courses();
        $s = $this->page($source, 'Handout');
        $t = $this->page($target, 'Handout');
        $this->waitForSecond();
        // A later timemodified, as when edited and saved without changes.
        global $DB;
        $DB->set_field('page', 'timemodified', time() + 1000, ['id' => $t->id]);
        $DB->set_field('page', 'revision', 7, ['id' => $t->id]);
        $c = comparer::compare($source->id, $target->id, 70);
        $this->assertSame(comparer::SAME, $this->row($c, $s)->status);

        // A file in the source's content makes them differ.
        get_file_storage()->create_file_from_string([
            'contextid' => \context_module::instance($s->cmid)->id, 'component' => 'mod_page', 'filearea' => 'content',
            'itemid' => 0, 'filepath' => '/', 'filename' => 'a.txt',
        ], 'file content');
        $c = comparer::compare($source->id, $target->id, 70);
        $this->assertSame(comparer::DIFFERS, $this->row($c, $s)->status);
    }

    public function test_book_chapters_are_compared(): void {
        $this->resetAfterTest();
        [$source, $target] = $this->courses();
        $gen = $this->getDataGenerator();
        $sb = $gen->create_module('book', ['course' => $source->id, 'name' => 'Book', 'section' => 1, 'intro' => 'B']);
        $tb = $gen->create_module('book', ['course' => $target->id, 'name' => 'Book', 'section' => 1, 'intro' => 'B']);
        $bookgen = $gen->get_plugin_generator('mod_book');
        $bookgen->create_chapter(['bookid' => $sb->id, 'title' => 'Ch 1', 'content' => 'One']);
        $bookgen->create_chapter(['bookid' => $tb->id, 'title' => 'Ch 1', 'content' => 'One']);
        $c = comparer::compare($source->id, $target->id, 70);
        $this->assertSame(comparer::SAME, $this->row($c, $sb)->status);

        $bookgen->create_chapter(['bookid' => $sb->id, 'title' => 'Ch 2', 'content' => 'Two']);
        $c = comparer::compare($source->id, $target->id, 70);
        $this->assertSame(comparer::DIFFERS, $this->row($c, $sb)->status);
    }

    public function test_quiz_questions_are_compared(): void {
        $this->resetAfterTest();
        [$source, $target] = $this->courses();
        $gen = $this->getDataGenerator();
        $qgen = $gen->get_plugin_generator('core_question');
        $sq = $gen->create_module('quiz', ['course' => $source->id, 'name' => 'Quiz', 'section' => 1, 'intro' => 'Q']);
        $tq = $gen->create_module('quiz', ['course' => $target->id, 'name' => 'Quiz', 'section' => 1, 'intro' => 'Q']);
        $c = comparer::compare($source->id, $target->id, 70);
        $this->assertSame(comparer::SAME, $this->row($c, $sq)->status, 'Two empty quizzes alike');
        foreach ([[$source, $sq, 'Two plus two?'], [$target, $tq, 'Two plus three?']] as [$course, $quiz, $text]) {
            $cat = $qgen->create_question_category(['contextid' => \context_course::instance($course->id)->id]);
            $q = $qgen->create_question('shortanswer', null, ['category' => $cat->id, 'name' => 'Sum',
                'questiontext' => ['text' => $text, 'format' => FORMAT_HTML]]);
            quiz_add_quiz_question($q->id, $quiz);
        }
        $c = comparer::compare($source->id, $target->id, 70);
        $this->assertSame(comparer::DIFFERS, $this->row($c, $sq)->status);
    }

    public function test_sections(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $source = $gen->create_course(['numsections' => 4, 'format' => 'topics']);
        $target = $gen->create_course(['numsections' => 2, 'format' => 'topics']);
        global $DB;
        $DB->set_field('course_sections', 'name', 'Intro', ['course' => $source->id, 'section' => 1]);
        $DB->set_field('course_sections', 'name', 'Welcome', ['course' => $target->id, 'section' => 1]);
        rebuild_course_cache($source->id, true);
        rebuild_course_cache($target->id, true);

        $c = comparer::compare($source->id, $target->id, 70);

        $this->assertSame(comparer::SAME, $c->sections[0]->status);
        $this->assertSame(comparer::RENAMED, $c->sections[1]->status);
        $this->assertSame('Intro', $c->sections[1]->sourcename);
        $this->assertSame('Welcome', $c->sections[1]->targetname);
        $this->assertSame(comparer::SAME, $c->sections[2]->status);
        $this->assertSame(comparer::MISSING, $c->sections[3]->status);
        $this->assertNull($c->sections[3]->targetname);
        $this->assertSame(['same' => 2, 'renamed' => 1, 'missing' => 2, 'onlyhere' => 0], $c->sectioncounts);

        $c = comparer::compare($target->id, $source->id, 70);
        $this->assertSame(comparer::ONLYHERE, $c->sections[4]->status);
    }

    /**
     * A quiz's time limit is a setting like any other: changing it should make the quizzes differ.
     */
    public function test_quiz_time_limit_change_is_seen(): void {
        $this->resetAfterTest();
        [$source, $target] = $this->courses();
        $gen = $this->getDataGenerator();
        $sq = $gen->create_module('quiz', ['course' => $source->id, 'name' => 'Timed quiz', 'section' => 1,
            'intro' => 'Q', 'timelimit' => 600]);
        $tq = $gen->create_module('quiz', ['course' => $target->id, 'name' => 'Timed quiz', 'section' => 1,
            'intro' => 'Q', 'timelimit' => 600]);
        $c = comparer::compare($source->id, $target->id, 70);
        $this->assertSame(comparer::SAME, $this->row($c, $sq)->status, 'Alike before the change');
        global $DB;
        $DB->set_field('quiz', 'timelimit', 3600, ['id' => $sq->id]);
        $c = comparer::compare($source->id, $target->id, 70);
        $this->assertSame(comparer::DIFFERS, $this->row($c, $sq)->status);
    }

    /**
     * Settings whose names look like dates or links between records, but are settings.
     *
     * @return array
     */
    public static function settings_provider(): array {
        return [
            'quiz time limit' => ['quiz', 'timelimit', 600, 3600],
            'lesson time limit' => ['lesson', 'timelimit', 0, 1200],
            'assignment time limit' => ['assign', 'timelimit', 0, 1800],
            'choice allow update' => ['choice', 'allowupdate', 0, 1],
            'assignment group submission' => ['assign', 'preventsubmissionnotingroup', 0, 1],
            'lesson next page' => ['lesson', 'nextpagedefault', 0, -1],
        ];
    }

    /**
     * A change to any of these settings makes the items differ.
     *
     * @dataProvider settings_provider
     * @param string $modname
     * @param string $field
     * @param int $before
     * @param int $after
     */
    public function test_settings_are_compared(string $modname, string $field, int $before, int $after): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser(); // The lesson generator saves files as the current user.
        [$source, $target] = $this->courses();
        $gen = $this->getDataGenerator();
        $record = ['name' => 'Item', 'section' => 1, 'intro' => 'Same', $field => $before];
        $s = $gen->create_module($modname, ['course' => $source->id] + $record);
        $gen->create_module($modname, ['course' => $target->id] + $record);
        $this->assertSame(comparer::SAME, $this->row(comparer::compare($source->id, $target->id, 70), $s)->status);
        $DB->set_field($modname, $field, $after, ['id' => $s->id]);
        $this->assertSame(comparer::DIFFERS, $this->row(comparer::compare($source->id, $target->id, 70), $s)->status);
    }

    /**
     * Dates still don't count: they differ from one run of a course to the next.
     */
    public function test_dates_are_not_compared(): void {
        global $DB;
        $this->resetAfterTest();
        [$source, $target] = $this->courses();
        $gen = $this->getDataGenerator();
        $record = ['name' => 'Essay', 'section' => 1, 'intro' => 'Write'];
        $s = $gen->create_module('assign', ['course' => $source->id] + $record);
        $gen->create_module('assign', ['course' => $target->id] + $record);
        $DB->update_record('assign', (object) ['id' => $s->id, 'duedate' => time() + DAYSECS,
            'allowsubmissionsfromdate' => time() - DAYSECS, 'cutoffdate' => time() + WEEKSECS,
            'gradingduedate' => time() + 2 * WEEKSECS]);
        $this->assertSame(comparer::SAME, $this->row(comparer::compare($source->id, $target->id, 70), $s)->status);
    }

    /**
     * A slot set to always use one version of its question is compared with that version, not
     * the latest.
     */
    public function test_quiz_pinned_question_version(): void {
        global $DB;
        $this->resetAfterTest();
        [$source, $target] = $this->courses();
        $gen = $this->getDataGenerator();
        $qgen = $gen->get_plugin_generator('core_question');
        $quizzes = [];
        $questions = [];
        foreach ([$source, $target] as $course) {
            $quiz = $gen->create_module('quiz', ['course' => $course->id, 'name' => 'Quiz', 'section' => 1, 'intro' => 'Q']);
            $cat = $qgen->create_question_category(['contextid' => \context_course::instance($course->id)->id]);
            $q = $qgen->create_question('shortanswer', null, ['category' => $cat->id, 'name' => 'Sum',
                'questiontext' => ['text' => 'Two plus two?', 'format' => FORMAT_HTML]]);
            quiz_add_quiz_question($q->id, $quiz);
            $quizzes[] = $quiz;
            $questions[] = $q;
        }
        // The source's question gets a new version, but its quiz keeps using version 1.
        $DB->set_field('question_references', 'version', 1,
            ['usingcontextid' => \context_module::instance($quizzes[0]->cmid)->id]);
        $qgen->update_question($questions[0], null, ['questiontext' => ['text' => 'Changed?', 'format' => FORMAT_HTML]]);

        $c = comparer::compare($source->id, $target->id, 70);
        $this->assertSame(comparer::SAME, $this->row($c, $quizzes[0])->status);
    }

    public function test_unnamed_sections_match_across_formats(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $source = $gen->create_course(['numsections' => 2, 'format' => 'weeks']);
        $target = $gen->create_course(['numsections' => 2, 'format' => 'topics']);
        $this->assertSame(comparer::SAME, comparer::compare($source->id, $target->id, 70)->sections[1]->status);

        // A name on one side is still a difference.
        $DB->set_field('course_sections', 'name', 'Unit 2', ['course' => $source->id, 'section' => 2]);
        rebuild_course_cache($source->id, true);
        $this->assertSame(comparer::RENAMED, comparer::compare($source->id, $target->id, 70)->sections[2]->status);
    }

    /**
     * Two unrelated activities with default settings and no text have the same fingerprint. The
     * other course's new one should not be offered as a rename of an unrelated one here, in
     * another section, because importing it would replace (delete) the one here.
     */
    public function test_unrelated_default_items_in_other_sections_are_not_renames(): void {
        $this->resetAfterTest();
        [$source, $target] = $this->courses();
        $gen = $this->getDataGenerator();
        $s = $gen->create_module('forum', ['course' => $source->id, 'name' => 'Week 3 discussion', 'section' => 3,
            'intro' => 'Discuss here.']);
        $gen->create_module('forum', ['course' => $target->id, 'name' => 'Group project chat', 'section' => 1,
            'intro' => 'Discuss here.']);
        $c = comparer::compare($source->id, $target->id, 70);
        $this->assertSame(comparer::MISSING, $this->row($c, $s)->status);
    }
}
