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

use cm_info;
use core_text;

/**
 * Compares the activities and resources of two courses, section by section.
 *
 * Each item of the other course (the source) is matched with one in this course (the target):
 *
 * - same: same type and name, same content
 * - differs: same type and name, different content
 * - renamed: same type and section, and identical content or a similar name
 * - missing: no match here
 *
 * Items of this course left unmatched are "onlyhere". Sections are matched by number: one only in
 * the other course is "missing", one whose name differs is "renamed" (two unnamed sections are the same,
 * whatever names their course formats give them). Content is compared through a fingerprint
 * of the activity's settings, text and files, leaving out ids and dates, which always differ
 * between courses.
 *
 * @package    local_templateupdate
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class comparer {

    /** Same type, name and content. */
    public const SAME = 'same';
    /** Same type and name, different content. */
    public const DIFFERS = 'differs';
    /** Probably the same item under another name. */
    public const RENAMED = 'renamed';
    /** Only in the other course. */
    public const MISSING = 'missing';
    /** Only in this course. */
    public const ONLYHERE = 'onlyhere';

    /** @var string[] Statuses that can be imported. */
    public const IMPORTABLE = [self::DIFFERS, self::RENAMED, self::MISSING];

    /** @var string[] Statuses whose import replaces an item of this course. */
    public const REPLACING = [self::DIFFERS, self::RENAMED];

    /**
     * @var string[] Fields left out of the fingerprint: ids, links between records, revisions,
     *     and assignments' nosubmissions, which restore works out again from the submission settings.
     */
    protected const IGNORED = ['id', 'course', 'name', 'cmid', 'coursemodule', 'bookid', 'lessonid', 'nosubmissions',
        'revision', 'prevpageid', 'nextpageid'];

    /**
     * @var string Fields that are dates, also left out: time* (but timelimit, a duration) and
     *     date, *duedate, *fromdate, cutoffdate. Not every name ending in "date": choices' allowupdate
     *     is a setting.
     */
    protected const IGNORED_PATTERN = '/^time(?!limit$)|^date$|(due|from|cutoff)date$/';

    /**
     * @var array Fields of one activity type also left out: ids of records that restore maps to new ones
     *     (or drops), and secrets made anew for each copy. An imported item would never be "same" otherwise.
     */
    protected const IGNORED_BY_MODULE = [
        'assign' => ['teamsubmissiongroupingid'],
        'bigbluebuttonbn' => ['meetingid', 'guestlinkuid', 'guestpassword', 'moderatorpass', 'viewerpass'],
        'data' => ['defaultsort'],
        'lesson' => ['activitylink', 'dependency'],
        'lti' => ['servicesalt'],
        'scorm' => ['launch'],
    ];

    /**
     * @var string Files that belong to people's work, not to the item (component/filearea): submissions,
     *     feedback, posts, entries. They aren't imported, so they don't make an item different.
     */
    protected const USER_FILES = '~^(assignsubmission_|assignfeedback_|grade/|question/response_'
        . '|mod_forum/(post|attachment)$|mod_glossary/(entry|attachment)$|mod_data/content$|mod_wiki/attachments$'
        . '|mod_lesson/essay_|mod_workshop/(submission|overallfeedback)_)~';

    /**
     * Compare two courses.
     *
     * @param int $sourceid The other course, where content comes from.
     * @param int $targetid This course, where content goes.
     * @param int $similarity How similar two names must be (percent) to count as renamed.
     * @return \stdClass sections (sectionnum => object with num, sourcename, targetname, status
     *     (same, missing, renamed or onlyhere), rows), rows (sourcecmid => row, for the source's
     *     items), counts (status => number of items), sectioncounts (status => number of sections)
     */
    public static function compare(int $sourceid, int $targetid, int $similarity): \stdClass {
        $source = self::items(get_course($sourceid));
        $target = self::items(get_course($targetid));

        // Pass 1: same type and name. In the same section first, then anywhere in the course.
        $matches = [];
        $taken = [];
        foreach ([true, false] as $samesection) {
            foreach ($source->items as $sid => $sitem) {
                if (isset($matches[$sid])) {
                    continue;
                }
                foreach ($target->items as $tid => $titem) {
                    if (isset($taken[$tid]) || $titem->modname !== $sitem->modname || $titem->key !== $sitem->key) {
                        continue;
                    }
                    if ($samesection && $titem->sectionnum !== $sitem->sectionnum) {
                        continue;
                    }
                    $status = $titem->fingerprint === $sitem->fingerprint ? self::SAME : self::DIFFERS;
                    $matches[$sid] = (object) ['status' => $status, 'target' => $tid, 'identical' => false];
                    $taken[$tid] = true;
                    break;
                }
            }
        }

        // Pass 2: renamed. In the same section only, with identical content or a similar name:
        // importing a rename replaces the item here, so unrelated items that merely look alike
        // (two forums with default settings) in different sections must not pair up. The best pairs
        // go first, so an item with a similar name doesn't take the one with identical content.
        $pairs = [];
        foreach ($source->items as $sid => $sitem) {
            if (isset($matches[$sid])) {
                continue;
            }
            foreach ($target->items as $tid => $titem) {
                if (isset($taken[$tid]) || $titem->modname !== $sitem->modname || $titem->sectionnum !== $sitem->sectionnum) {
                    continue;
                }
                // Two items with nothing in them (empty subsections) are not alike for that.
                $identical = $titem->fingerprint !== '' && $titem->fingerprint === $sitem->fingerprint;
                similar_text($sitem->key, $titem->key, $score);
                if ($identical || $score >= $similarity) {
                    $pairs[] = (object) ['source' => $sid, 'target' => $tid, 'score' => $score, 'identical' => $identical];
                }
            }
        }
        usort($pairs, fn($a, $b) => [$b->identical, $b->score] <=> [$a->identical, $a->score]);
        foreach ($pairs as $pair) {
            if (!isset($matches[$pair->source]) && !isset($taken[$pair->target])) {
                $matches[$pair->source] = (object) ['status' => self::RENAMED, 'target' => $pair->target,
                    'identical' => $pair->identical];
                $taken[$pair->target] = true;
            }
        }

        // Rows, section by section: the source's items in order, then this course's extras.
        $result = (object) ['sections' => [], 'rows' => [], 'counts' => array_fill_keys(
            [self::SAME, self::DIFFERS, self::RENAMED, self::MISSING, self::ONLYHERE], 0),
            'sectioncounts' => array_fill_keys([self::SAME, self::RENAMED, self::MISSING, self::ONLYHERE], 0)];
        $nums = array_unique(array_merge(array_keys($source->sections), array_keys($target->sections)));
        sort($nums);
        foreach ($nums as $num) {
            $sourcename = $source->sections[$num] ?? null;
            $targetname = $target->sections[$num] ?? null;
            if ($targetname === null) {
                $status = self::MISSING;
            } else if ($sourcename === null) {
                $status = self::ONLYHERE;
            } else if ($sourcename === $targetname) {
                $status = self::SAME;
            } else {
                // Two unnamed sections are alike, even when their formats name them differently
                // (weeks by date, topics by number): renaming one could not change that.
                $unnamed = $source->rawsectionnames[$num] === '' && $target->rawsectionnames[$num] === '';
                $status = $unnamed ? self::SAME : self::RENAMED;
            }
            $result->sections[$num] = (object) [
                'num' => $num,
                'sourcename' => $sourcename,
                'targetname' => $targetname,
                'status' => $status,
                'rows' => [],
            ];
            $result->sectioncounts[$status]++;
        }
        foreach ($source->items as $sid => $sitem) {
            $match = $matches[$sid] ?? null;
            $row = (object) [
                'status' => $match ? $match->status : self::MISSING,
                'source' => $sitem,
                'target' => $match ? $target->items[$match->target] : null,
                'identical' => $match && $match->identical,
            ];
            $result->sections[$sitem->sectionnum]->rows[] = $row;
            $result->rows[$sid] = $row;
            $result->counts[$row->status]++;
        }
        foreach ($target->items as $tid => $titem) {
            if (!isset($taken[$tid])) {
                $result->sections[$titem->sectionnum]->rows[] = (object) [
                    'status' => self::ONLYHERE, 'source' => null, 'target' => $titem, 'identical' => false,
                ];
                $result->counts[self::ONLYHERE]++;
            }
        }
        return $result;
    }

    /**
     * A course's sections and items, in course order.
     *
     * @param \stdClass $course
     * @return \stdClass sections (sectionnum => name as shown), rawsectionnames (sectionnum => name as
     *     set, '' when unnamed), items (cmid => item)
     */
    public static function items(\stdClass $course): \stdClass {
        $modinfo = get_fast_modinfo($course);
        $out = (object) ['sections' => [], 'rawsectionnames' => [], 'items' => []];
        foreach ($modinfo->get_section_info_all() as $section) {
            // Subsections come with their activity.
            if ($section->is_delegated()) {
                continue;
            }
            $out->sections[(int) $section->section] = get_section_name($course, $section);
            $out->rawsectionnames[(int) $section->section] = trim((string) $section->name);
            $position = 0;
            foreach ($modinfo->sections[$section->section] ?? [] as $cmid) {
                $cm = $modinfo->get_cm($cmid);
                // Moodle 5's question banks are activities that don't show on the course page.
                $hidden = defined('FEATURE_CAN_DISPLAY') && !plugin_supports('mod', $cm->modname, FEATURE_CAN_DISPLAY, true);
                if ($cm->deletioninprogress || $hidden) {
                    continue;
                }
                $out->items[(int) $cm->id] = (object) [
                    'cmid' => (int) $cm->id,
                    'modname' => $cm->modname,
                    'modfullname' => $cm->modfullname,
                    'name' => $cm->get_formatted_name(),
                    'key' => self::key($cm->name),
                    'sectionnum' => (int) $section->section,
                    'position' => $position++,
                    'url' => $cm->url ? $cm->url->out(false) : null,
                    'icon' => $cm->get_icon_url()->out(false),
                    'visible' => (bool) $cm->visible,
                    'fingerprint' => self::fingerprint($cm),
                ];
            }
        }
        return $out;
    }

    /**
     * A name, as compared: lower case, without extra spaces.
     *
     * @param string $name
     * @return string
     */
    public static function key(string $name): string {
        return core_text::strtolower(trim(preg_replace('/\s+/u', ' ', strip_tags($name))));
    }

    /**
     * What an item contains, as a hash: its settings and text (without ids, dates and its name),
     * its files, and the parts some activities keep in other tables (see parts()). A subsection's
     * content is its description and the items in it.
     *
     * @param cm_info $cm
     * @return string '' for an empty subsection.
     */
    public static function fingerprint(cm_info $cm): string {
        global $DB;
        if ($cm->modname === 'subsection') {
            return self::subsection_fingerprint($cm);
        }
        $parts = [];

        $instance = $DB->get_record($cm->modname, ['id' => $cm->instance]);
        if ($instance) {
            $ignored = array_flip(self::IGNORED_BY_MODULE[$cm->modname] ?? []);
            $parts['instance'] = self::clean(array_diff_key((array) $instance, $ignored));
        }

        $files = $DB->get_records_sql(
            "SELECT id, component, filearea, filepath, filename, contenthash
               FROM {files}
              WHERE contextid = :contextid AND filename <> '.' AND component NOT IN ('backup', 'user')
           ORDER BY component, filearea, filepath, filename",
            ['contextid' => $cm->context->id]
        );
        $files = array_filter($files, fn($f) => !preg_match(self::USER_FILES, "$f->component/$f->filearea"));
        $parts['files'] = array_values(array_map(
            fn($f) => "$f->component/$f->filearea$f->filepath$f->filename:$f->contenthash", $files));

        return sha1(json_encode($parts + self::parts($cm)));
    }

    /**
     * What a subsection contains, as a hash.
     *
     * @param cm_info $cm
     * @return string '' when it is empty.
     */
    protected static function subsection_fingerprint(cm_info $cm): string {
        $modinfo = $cm->get_modinfo();
        $section = $modinfo->get_section_info_by_component('mod_subsection', $cm->instance);
        if (!$section) {
            return '';
        }
        $items = [];
        foreach ($modinfo->sections[$section->section] ?? [] as $cmid) {
            $child = $modinfo->get_cm($cmid);
            if (!$child->deletioninprogress) {
                $items[] = [$child->modname, self::key($child->name), self::fingerprint($child)];
            }
        }
        $summary = self::text($section->summary);
        return $items || $summary !== '' ? sha1(json_encode([$summary, $items])) : '';
    }

    /**
     * The parts of an activity's content kept in other tables than its own.
     *
     * @param cm_info $cm
     * @return array
     */
    protected static function parts(cm_info $cm): array {
        global $DB;
        $parts = [];
        $id = $cm->instance;
        $records = fn(string $table, array $where, string $sort, string $fields) => array_values(array_map(
            fn($r) => self::clean((array) $r), $DB->get_records($table, $where, $sort, $fields)));
        switch ($cm->modname) {
            case 'assign':
                // Submission and feedback types, with their settings. One that is off may have none.
                foreach ($DB->get_records('assign_plugin_config', ['assignment' => $id]) as $config) {
                    $parts['plugins']["$config->subtype/$config->plugin"][$config->name] = self::text($config->value);
                }
                $parts['plugins'] = array_filter($parts['plugins'] ?? [], fn($p) => !empty($p['enabled']));
                array_walk($parts['plugins'], fn(&$p) => ksort($p));
                ksort($parts['plugins']);
                break;
            case 'book':
                $parts['chapters'] = $records('book_chapters', ['bookid' => $id], 'pagenum',
                    'id, pagenum, subchapter, title, content, hidden');
                break;
            case 'choice':
                $parts['options'] = $records('choice_options', ['choiceid' => $id], 'id', 'id, text, maxanswers');
                break;
            case 'data':
                // The name of a field is part of the content, unlike the activity's: compared as "field".
                $parts['fields'] = $records('data_fields', ['dataid' => $id], 'id', 'id, type, name AS field, description, required,
                    param1, param2, param3, param4, param5, param6, param7, param8, param9, param10');
                break;
            case 'feedback':
                $parts['items'] = self::feedback_items($id);
                break;
            case 'lesson':
                $parts['pages'] = self::lesson_pages($id);
                break;
            case 'quiz':
                $parts['questions'] = self::quiz_questions($id, (int) $cm->context->id);
                $parts['sections'] = $records('quiz_sections', ['quizid' => $id], 'firstslot',
                    'id, firstslot, heading, shufflequestions');
                $parts['feedback'] = $records('quiz_feedback', ['quizid' => $id], 'mingrade DESC, id',
                    'id, feedbacktext, mingrade, maxgrade');
                break;
        }
        return $parts;
    }

    /**
     * A feedback's questions in order. One that depends on another says which by its place.
     *
     * @param int $feedbackid
     * @return array
     */
    protected static function feedback_items(int $feedbackid): array {
        global $DB;
        $items = $DB->get_records('feedback_item', ['feedback' => $feedbackid], 'position, id', 'id, name AS question, label,
            presentation, typ, hasvalue, required, dependitem, dependvalue, options');
        $places = array_flip(array_keys($items));
        foreach ($items as $item) {
            $item->dependitem = $places[$item->dependitem] ?? null;
        }
        return array_values(array_map(fn($i) => self::clean((array) $i), $items));
    }

    /**
     * A lesson's pages with their answers, in the order they are linked (restore may number them in
     * another one). An answer that jumps to a page says which by its place.
     *
     * @param int $lessonid
     * @return array
     */
    protected static function lesson_pages(int $lessonid): array {
        global $DB;
        $pages = $DB->get_records('lesson_pages', ['lessonid' => $lessonid], 'id',
            'id, prevpageid, nextpageid, qtype, qoption, title, contents');
        $ordered = [];
        $first = array_filter($pages, fn($p) => !$p->prevpageid);
        for ($page = reset($first); $page && !isset($ordered[$page->id]); $page = $pages[$page->nextpageid] ?? null) {
            $ordered[$page->id] = $page;
        }
        $ordered += $pages;
        $places = array_flip(array_keys($ordered));
        foreach ($ordered as $page) {
            $page->answers = [];
        }
        foreach ($DB->get_records('lesson_answers', ['lessonid' => $lessonid], 'id',
                'id, pageid, jumpto, grade, score, flags, answer, response') as $answer) {
            if (isset($ordered[$answer->pageid])) {
                // Zero and below are not pages: this page, the next one, the end.
                $answer->jumpto = $answer->jumpto > 0 ? 'page' . ($places[$answer->jumpto] ?? '') : (int) $answer->jumpto;
                $page = $ordered[$answer->pageid];
                unset($answer->pageid);
                $page->answers[] = self::clean((array) $answer);
            }
        }
        return array_values(array_map(fn($p) => self::clean((array) $p), $ordered));
    }

    /**
     * The questions a quiz uses, slot by slot: the version the slot uses (the latest that isn't a
     * draft, unless it is set to always use one) with its name, text and answers, or "random" for
     * a random slot (its category differs from course to course).
     *
     * @param int $quizid
     * @param int $contextid The quiz's context.
     * @return string[]
     */
    protected static function quiz_questions(int $quizid, int $contextid): array {
        global $DB;
        $fixed = $DB->get_records_sql(
            "SELECT qs.slot, q.id, q.qtype, q.name, q.questiontext
               FROM {quiz_slots} qs
               JOIN {question_references} qr ON qr.itemid = qs.id AND qr.component = 'mod_quiz'
                    AND qr.questionarea = 'slot' AND qr.usingcontextid = :contextid
               JOIN {question_versions} qv ON qv.questionbankentryid = qr.questionbankentryid
               JOIN {question} q ON q.id = qv.questionid
              WHERE qs.quizid = :quizid
                AND qv.version = COALESCE(qr.version,
                    (SELECT MAX(v.version) FROM {question_versions} v
                      WHERE v.questionbankentryid = qr.questionbankentryid AND v.status <> 'draft'),
                    (SELECT MAX(v.version) FROM {question_versions} v
                      WHERE v.questionbankentryid = qr.questionbankentryid))
           ORDER BY qs.slot",
            ['quizid' => $quizid, 'contextid' => $contextid]
        );
        $answers = [];
        foreach ($DB->get_records_list('question_answers', 'question', array_column($fixed, 'id'), 'id') as $a) {
            $answers[$a->question][] = [self::text($a->answer), (float) $a->fraction, self::text($a->feedback)];
        }
        $slots = [];
        foreach ($DB->get_records('quiz_slots', ['quizid' => $quizid], 'slot', 'id, slot, maxmark') as $slot) {
            $q = $fixed[$slot->slot] ?? null;
            if (!$q) {
                $slots[] = 'random:' . $slot->maxmark;
                continue;
            }
            $slots[] = sha1(implode('|', [$q->qtype, self::key($q->name), self::text($q->questiontext),
                json_encode($answers[$q->id] ?? [])])) . ':' . $slot->maxmark;
        }
        return $slots;
    }

    /**
     * A record without the fields that always differ between courses (ids, dates, revisions) or
     * that are compared separately (the name), with its text tidied.
     *
     * @param array $record
     * @return array
     */
    protected static function clean(array $record): array {
        foreach (array_keys($record) as $field) {
            if (in_array($field, self::IGNORED, true) || preg_match(self::IGNORED_PATTERN, $field)) {
                unset($record[$field]);
            } else if (is_string($record[$field])) {
                $record[$field] = self::text($record[$field]);
            }
        }
        ksort($record);
        return $record;
    }

    /**
     * Text as compared: without differences in spacing.
     *
     * @param string|null $text
     * @return string
     */
    protected static function text(?string $text): string {
        return trim(preg_replace('/\s+/u', ' ', (string) $text));
    }
}
