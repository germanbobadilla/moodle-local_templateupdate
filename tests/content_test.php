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
 * Tests for what counts as the same content, activity by activity, and for subsections and access
 * restrictions through an import.
 *
 * @package    local_templateupdate
 * @category   test
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_templateupdate\local\comparer
 * @covers     \local_templateupdate\local\importer
 */
final class content_test extends \advanced_testcase {

    /** @var \stdClass The other course. */
    protected $source;

    /** @var \stdClass This course. */
    protected $target;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('coursebinenable', 1, 'tool_recyclebin');
        set_config('enableavailability', 1);
        \core\plugininfo\mod::enable_plugin('subsection', 1);
        $options = ['numsections' => 2, 'format' => 'topics', 'enablecompletion' => 1];
        $this->source = $this->getDataGenerator()->create_course($options);
        $this->target = $this->getDataGenerator()->create_course($options);
    }

    /**
     * An activity in section 1.
     *
     * @param string $modname
     * @param \stdClass $course
     * @param string $name
     * @param array $options
     * @return \stdClass
     */
    protected function add(string $modname, \stdClass $course, string $name = 'Item', array $options = []): \stdClass {
        return $this->getDataGenerator()->create_module($modname,
            $options + ['course' => $course->id, 'section' => 1, 'name' => $name, 'intro' => 'Intro']);
    }

    /**
     * The number of a subsection's own section.
     *
     * @param \stdClass $subsection
     * @return int
     */
    protected function sectionnum(\stdClass $subsection): int {
        $modinfo = get_fast_modinfo($subsection->course);
        return (int) $modinfo->get_section_info_by_component('mod_subsection', $subsection->id)->section;
    }

    /**
     * How an item of the other course compares.
     *
     * @param int $cmid
     * @return string
     */
    protected function item_status(int $cmid): string {
        return comparer::compare($this->source->id, $this->target->id, 70)->rows[$cmid]->status;
    }

    /**
     * Import an item.
     *
     * @param int $cmid
     * @param int|null $replace
     * @param int $section
     * @return \stdClass
     */
    protected function import(int $cmid, ?int $replace = null, int $section = 1): \stdClass {
        $map = [];
        return (new importer($this->target->id, get_admin()->id))->import_item(
            (object) ['cmid' => $cmid, 'section' => $section, 'replace' => $replace, 'after' => []], $map);
    }

    /**
     * Restrict an item until another condition is met.
     *
     * @param int $cmid
     * @param \stdClass $condition
     */
    protected function restrict(int $cmid, \stdClass $condition): void {
        global $DB;
        $DB->set_field('course_modules', 'availability',
            json_encode(\core_availability\tree::get_root_json([$condition])), ['id' => $cmid]);
        rebuild_course_cache($DB->get_field('course_modules', 'course', ['id' => $cmid]), true);
    }

    public function test_student_files_do_not_make_an_item_different(): void {
        $s = $this->add('assign', $this->source);
        $t = $this->add('assign', $this->target);
        foreach ([['assignsubmission_file', 'submission_files'], ['assignfeedback_file', 'feedback_files'],
                ['grade', 'feedback']] as [$component, $filearea]) {
            get_file_storage()->create_file_from_string(['contextid' => \context_module::instance($t->cmid)->id,
                'component' => $component, 'filearea' => $filearea, 'itemid' => 1, 'filepath' => '/',
                'filename' => 'essay.txt'], 'Student work');
        }
        $this->assertSame(comparer::SAME, $this->item_status($s->cmid));
    }

    /**
     * Activities whose copies must compare as the same.
     *
     * @return array
     */
    public static function activities(): array {
        $modnames = ['assign', 'bigbluebuttonbn', 'book', 'choice', 'data', 'feedback',
            'folder', 'forum', 'glossary', 'h5pactivity', 'imscp', 'label', 'lesson', 'lti', 'page', 'quiz', 'resource', 'scorm',
            'survey', 'url', 'wiki', 'workshop'];
        return array_combine($modnames, array_map(fn($modname) => [$modname], $modnames));
    }

    /**
     * A copy of an activity compares as the same.
     *
     * @dataProvider activities
     * @param string $modname
     */
    public function test_an_imported_activity_is_the_same(string $modname): void {
        global $DB;
        $gen = $this->getDataGenerator();
        if (!\core_component::get_component_directory("mod_$modname")) {
            // Moodle 5 no longer comes with some, such as survey.
            $this->markTestSkipped("This Moodle has no $modname activity.");
        }
        \core\plugininfo\mod::enable_plugin($modname, 1);
        $options = [];
        if ($modname === 'assign') {
            $grouping = $gen->create_grouping(['courseid' => $this->source->id]);
            $options = ['teamsubmission' => 1, 'teamsubmissiongroupingid' => $grouping->id];
        }
        $s = $this->add($modname, $this->source, 'Item', $options);
        if ($modname === 'data') {
            $field = $gen->get_plugin_generator('mod_data')->create_field((object) ['type' => 'text', 'name' => 'One'], $s);
            $DB->set_field('data', 'defaultsort', $field->field->id, ['id' => $s->id]);
        } else if ($modname === 'choice') {
            $this->assertTrue($DB->record_exists('choice_options', ['choiceid' => $s->id]));
        } else if ($modname === 'feedback') {
            $fgen = $gen->get_plugin_generator('mod_feedback');
            $first = $fgen->create_item_multichoice($s, ['values' => "a\nb"]);
            $fgen->create_item_textfield($s, ['name' => 'Why?', 'dependitem' => $first->id, 'dependvalue' => 'a']);
        }
        $this->import($s->cmid);
        $this->assertSame(comparer::SAME, $this->item_status($s->cmid));
    }

    /**
     * Restore numbers a lesson's pages by their links, not in the order they were made.
     */
    public function test_an_imported_lesson_with_inserted_pages_is_the_same(): void {
        global $DB;
        $lgen = $this->getDataGenerator()->get_plugin_generator('mod_lesson');
        $s = $this->add('lesson', $this->source);
        // Each page goes first, before the ones made earlier.
        foreach (['Three', 'Two', 'One'] as $title) {
            $page = $lgen->create_question_truefalse($s, ['title' => $title]);
        }
        $last = $DB->get_field('lesson_pages', 'id', ['lessonid' => $s->id, 'title' => 'Three']);
        $DB->execute('UPDATE {lesson_answers} SET jumpto = ? WHERE pageid = ?', [$last, $page->id]);
        $this->import($s->cmid);
        $this->assertSame(comparer::SAME, $this->item_status($s->cmid));
    }

    /**
     * Changes to the parts activities keep in other tables: table, field, and how its rows are found.
     *
     * @return array
     */
    public static function parts(): array {
        return [
            'choice option' => ['choice', 'choice_options', 'text', 'choiceid'],
            'assignment submission type' => ['assign', 'assign_plugin_config', 'value', 'assignment'],
            'lesson answer' => ['lesson', 'lesson_answers', 'answer', 'lessonid'],
            'feedback question' => ['feedback', 'feedback_item', 'name', 'feedback'],
            'database field' => ['data', 'data_fields', 'name', 'dataid'],
            'quiz section' => ['quiz', 'quiz_sections', 'heading', 'quizid'],
            'quiz question answer' => ['quiz', 'question_answers', 'answer', 'question'],
        ];
    }

    /**
     * A change in a part kept in another table makes the item differ.
     *
     * @dataProvider parts
     * @param string $modname
     * @param string $table
     * @param string $field
     * @param string $parentfield
     */
    public function test_a_change_in_a_part_is_seen(string $modname, string $table, string $field, string $parentfield): void {
        global $DB;
        $gen = $this->getDataGenerator();
        foreach ([$this->target, $this->source] as $course) {
            $item = $this->add($modname, $course);
            $parentid = $item->id;
            if ($modname === 'lesson') {
                $gen->get_plugin_generator('mod_lesson')->create_question_truefalse($item, [
                    'title' => 'Page',
                    'contents_editor' => ['text' => 'True?', 'format' => FORMAT_HTML, 'itemid' => 0],
                    'answer_editor' => [['text' => 'Yes', 'format' => FORMAT_HTML], ['text' => 'No', 'format' => FORMAT_HTML]],
                ]);
            } else if ($modname === 'feedback') {
                $gen->get_plugin_generator('mod_feedback')->create_item_textfield($item, ['name' => 'One']);
            } else if ($modname === 'data') {
                $gen->get_plugin_generator('mod_data')->create_field(
                    (object) ['type' => 'text', 'name' => 'One', 'description' => 'Field'], $item);
            } else if ($modname === 'quiz') {
                $question = $this->question($course, $item);
                $parentid = $table === 'question_answers' ? $question->id : $item->id;
            }
        }
        $this->assertSame(comparer::SAME, $this->item_status($item->cmid));

        // The last one made is the other course's.
        $where = [$parentfield => $parentid] + ($modname === 'assign' ? ['subtype' => 'assignsubmission', 'plugin' => 'file',
            'name' => 'enabled'] : []);
        $new = $modname === 'assign' ? '1' : 'Changed';
        $old = $DB->get_fieldset($table, $field, $where);
        $this->assertNotEmpty($old);
        $this->assertNotContains($new, $old);
        $DB->set_field($table, $field, $new, $where);
        $this->assertSame(comparer::DIFFERS, $this->item_status($item->cmid));
    }

    /**
     * Put a short answer question in a quiz.
     *
     * @param \stdClass $course
     * @param \stdClass $quiz
     * @return \stdClass
     */
    protected function question(\stdClass $course, \stdClass $quiz): \stdClass {
        $qgen = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $qgen->create_question_category(['contextid' => \context_course::instance($course->id)->id]);
        $question = $qgen->create_question('shortanswer', null, ['category' => $category->id, 'name' => 'Question']);
        quiz_add_quiz_question($question->id, $quiz);
        return $question;
    }

    public function test_a_draft_of_a_question_is_not_compared(): void {
        global $DB;
        $s = $this->add('quiz', $this->source);
        $t = $this->add('quiz', $this->target);
        $question = $this->question($this->source, $s);
        $this->question($this->target, $t);
        $draft = $this->getDataGenerator()->get_plugin_generator('core_question')->update_question($question, null,
            ['name' => 'Draft']);
        $this->assertSame(comparer::DIFFERS, $this->item_status($s->cmid));
        $DB->set_field('question_versions', 'status', 'draft', ['questionid' => $draft->id]);
        $this->assertSame(comparer::SAME, $this->item_status($s->cmid));
    }

    public function test_identical_content_is_paired_before_similar_names(): void {
        $similar = $this->add('page', $this->source, 'Week 1 notes', ['content' => 'New']);
        $identical = $this->add('page', $this->source, 'Something else', ['content' => 'The same']);
        $this->add('page', $this->target, 'Week 2 notes', ['content' => 'The same']);
        $this->assertSame(comparer::MISSING, $this->item_status($similar->cmid));
        $this->assertSame(comparer::RENAMED, $this->item_status($identical->cmid));
        $this->assertTrue(comparer::compare($this->source->id, $this->target->id, 70)->rows[$identical->cmid]->identical);
    }

    public function test_unrelated_subsections_are_not_renames(): void {
        $s = $this->add('subsection', $this->source, 'Readings');
        $this->add('subsection', $this->target, 'Zoo homework');
        $this->assertSame(comparer::MISSING, $this->item_status($s->cmid));
    }

    public function test_subsection_content_is_compared_and_imported(): void {
        $s = $this->add('subsection', $this->source, 'Sub');
        $t = $this->add('subsection', $this->target, 'Sub');
        $this->assertSame(comparer::SAME, $this->item_status($s->cmid));
        $this->add('page', $this->source, 'Inside', ['section' => $this->sectionnum($s)]);
        $this->assertSame(comparer::DIFFERS, $this->item_status($s->cmid));

        $this->import($s->cmid, $t->cmid);

        $names = array_map(fn($cm) => $cm->name, array_values(get_fast_modinfo($this->target->id)->get_cms()));
        $this->assertEqualsCanonicalizing(['Sub', 'Inside'], $names);
        $this->assertSame(comparer::SAME, $this->item_status($s->cmid));
    }

    /**
     * Subsections are numbered after the course's sections, so one here can hold the number of a
     * section that is missing.
     */
    public function test_missing_section_whose_number_a_subsection_has(): void {
        global $DB;
        // Sections 1 and 2 here, and the subsection's is number 3: imported, so the importer knows it.
        $sub = $this->add('subsection', $this->source, 'Sub');
        $importer = new importer($this->target->id, get_admin()->id);
        $map = [];
        $importer->import_item((object) ['cmid' => $sub->cmid, 'section' => 1, 'replace' => null, 'after' => []], $map);

        course_create_sections_if_missing($this->source->id, 3);
        $DB->set_field('course_sections', 'name', 'Unit 3', ['course' => $this->source->id, 'section' => 3]);
        rebuild_course_cache($this->source->id, true);
        $page = $this->add('page', $this->source, 'In unit 3', ['section' => 3]);
        $this->assertSame(comparer::MISSING, comparer::compare($this->source->id, $this->target->id, 70)->sections[3]->status);

        // Items bring their section with them.
        $importer->import_item((object) ['cmid' => $page->cmid, 'section' => 3, 'replace' => null, 'after' => []], $map);

        $c = comparer::compare($this->source->id, $this->target->id, 70);
        $this->assertSame(comparer::SAME, $c->sections[3]->status);
        $this->assertSame('Unit 3', $c->sections[3]->targetname);
        $this->assertSame(3, $c->rows[$page->cmid]->target->sectionnum);
        $this->assertSame(comparer::SAME, $c->rows[$sub->cmid]->status);
    }

    public function test_restrictions_follow_a_replaced_item(): void {
        global $DB;
        $options = ['grade' => 100, 'completion' => 1];
        $s = $this->add('assign', $this->source, 'Essay', ['intro' => 'New'] + $options);
        $t = $this->add('assign', $this->target, 'Essay', ['intro' => 'Old'] + $options);
        $oncompletion = $this->add('page', $this->target, 'After it');
        $this->restrict($oncompletion->cmid, \availability_completion\condition::get_json($t->cmid, COMPLETION_COMPLETE));
        $ongrade = $this->add('page', $this->target, 'After passing');
        $where = ['itemmodule' => 'assign', 'courseid' => $this->target->id];
        $this->restrict($ongrade->cmid, \availability_grade\condition::get_json(
            (int) $DB->get_field('grade_items', 'id', $where), 50));

        $result = $this->import($s->cmid, $t->cmid);

        $condition = fn($cmid) => json_decode($DB->get_field('course_modules', 'availability', ['id' => $cmid]))->c[0];
        $this->assertSame($result->cmid, $condition($oncompletion->cmid)->cm);
        $this->assertSame((int) $DB->get_field('grade_items', 'id', $where), $condition($ongrade->cmid)->id);
        $this->assertSame([], $result->warnings);
    }

    public function test_warns_when_a_restriction_did_not_come_along(): void {
        $first = $this->add('page', $this->source, 'First', ['completion' => 1]);
        $next = $this->add('page', $this->source, 'Next');
        $this->restrict($next->cmid, \availability_completion\condition::get_json($first->cmid, COMPLETION_COMPLETE));
        $this->assertSame([get_string('warning_availability', 'local_templateupdate')], $this->import($next->cmid)->warnings);
    }

    /**
     * The bin keeps nothing when automated backups leave activities out: nothing may be replaced.
     */
    public function test_replace_refused_when_the_bin_keeps_nothing(): void {
        set_config('backup_auto_activities', 0, 'backup');
        $s = $this->add('page', $this->source, 'Notes', ['content' => 'New']);
        $t = $this->add('page', $this->target, 'Notes', ['content' => 'Old']);
        $this->expectExceptionMessage(get_string('error_recyclebin', 'local_templateupdate'));
        $this->import($s->cmid, $t->cmid);
    }
}
