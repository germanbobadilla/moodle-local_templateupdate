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
                    $matches[$sid] = (object) ['status' => $status, 'target' => $tid, 'score' => 100];
                    $taken[$tid] = true;
                    break;
                }
            }
        }

        // Pass 2: renamed. In the same section only, with identical content or a similar name:
        // importing a rename replaces the item here, so unrelated items that merely look alike
        // (two forums with default settings) in different sections must not pair up.
        foreach ($source->items as $sid => $sitem) {
            if (isset($matches[$sid])) {
                continue;
            }
            $best = null;
            foreach ($target->items as $tid => $titem) {
                if (isset($taken[$tid]) || $titem->modname !== $sitem->modname || $titem->sectionnum !== $sitem->sectionnum) {
                    continue;
                }
                if ($titem->fingerprint === $sitem->fingerprint) {
                    $score = 200;
                } else {
                    similar_text($sitem->key, $titem->key, $score);
                    if ($score < $similarity) {
                        continue;
                    }
                }
                if (!$best || $score > $best->score) {
                    $best = (object) ['status' => self::RENAMED, 'target' => $tid, 'score' => $score];
                }
            }
            if ($best) {
                $matches[$sid] = $best;
                $taken[$best->target] = true;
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
                'identical' => $match && $match->score === 200,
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
            // Subsections (Moodle 5) come with their activity.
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
     * its files, and the parts some activities keep in other tables (book chapters, lesson pages,
     * quiz questions).
     *
     * @param cm_info $cm
     * @return string
     */
    public static function fingerprint(cm_info $cm): string {
        global $DB;
        $parts = [];

        $instance = $DB->get_record($cm->modname, ['id' => $cm->instance]);
        if ($instance) {
            $parts['instance'] = self::clean((array) $instance);
        }

        $files = $DB->get_records_sql(
            "SELECT id, component, filearea, filepath, filename, contenthash
               FROM {files}
              WHERE contextid = :contextid AND filename <> '.' AND component NOT IN ('backup', 'user')
           ORDER BY component, filearea, filepath, filename",
            ['contextid' => $cm->context->id]
        );
        $parts['files'] = array_values(array_map(
            fn($f) => "$f->component/$f->filearea$f->filepath$f->filename:$f->contenthash", $files));

        switch ($cm->modname) {
            case 'book':
                $parts['chapters'] = array_values(array_map(fn($c) => self::clean((array) $c),
                    $DB->get_records('book_chapters', ['bookid' => $cm->instance], 'pagenum',
                        'id, pagenum, subchapter, title, content, hidden')));
                break;
            case 'lesson':
                $parts['pages'] = array_values(array_map(fn($p) => self::clean((array) $p),
                    $DB->get_records('lesson_pages', ['lessonid' => $cm->instance], 'id',
                        'id, qtype, qoption, title, contents')));
                break;
            case 'quiz':
                $parts['questions'] = self::quiz_questions((int) $cm->instance, (int) $cm->context->id);
                break;
        }
        return sha1(json_encode($parts));
    }

    /**
     * The questions a quiz uses, slot by slot: the version the slot uses (the latest, unless it
     * is set to always use one) with its name and text, or "random"
     * for a random slot (its category differs from course to course).
     *
     * @param int $quizid
     * @param int $contextid The quiz's context.
     * @return string[]
     */
    protected static function quiz_questions(int $quizid, int $contextid): array {
        global $DB;
        $fixed = $DB->get_records_sql(
            "SELECT qs.slot, q.qtype, q.name, q.questiontext
               FROM {quiz_slots} qs
               JOIN {question_references} qr ON qr.itemid = qs.id AND qr.component = 'mod_quiz'
                    AND qr.questionarea = 'slot' AND qr.usingcontextid = :contextid
               JOIN {question_versions} qv ON qv.questionbankentryid = qr.questionbankentryid
               JOIN {question} q ON q.id = qv.questionid
              WHERE qs.quizid = :quizid
                AND qv.version = COALESCE(qr.version, (SELECT MAX(v.version) FROM {question_versions} v
                                                        WHERE v.questionbankentryid = qr.questionbankentryid))
           ORDER BY qs.slot",
            ['quizid' => $quizid, 'contextid' => $contextid]
        );
        $slots = [];
        foreach ($DB->get_records('quiz_slots', ['quizid' => $quizid], 'slot', 'id, slot, maxmark') as $slot) {
            $q = $fixed[$slot->slot] ?? null;
            $slots[] = $q ? sha1($q->qtype . '|' . self::key($q->name) . '|' . self::text($q->questiontext)) . ':' . $slot->maxmark
                : 'random:' . $slot->maxmark;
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
