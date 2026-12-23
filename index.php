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

/**
 * Compare this course with another one, side by side, and import what it is missing or what
 * changed. Compare tab: step 1 finds the other course, step 2 shows the comparison and runs the
 * import, while the teacher watches. Report tab: the imports into this course.
 *
 * @package    local_templateupdate
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_templateupdate\form\choose_course;
use local_templateupdate\local\comparer;
use local_templateupdate\local\importer;
use local_templateupdate\local\jobs;

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

$courseid = required_param('id', PARAM_INT);
$sourceid = optional_param('source', 0, PARAM_INT);
$view = optional_param('view', 'compare', PARAM_ALPHA);

$course = get_course($courseid);
$context = context_course::instance($course->id);
require_login($course);
if (!local_templateupdate_can_compare($context)) {
    throw new required_capability_exception($context, 'local/templateupdate:compare', 'nopermissions', '');
}

$url = new moodle_url('/local/templateupdate/index.php', ['id' => $course->id]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('updatefrom', 'local_templateupdate') . ': ' . $course->shortname);
$PAGE->set_heading($course->fullname);
$courseurl = new moodle_url('/course/view.php', ['id' => $course->id]);

// Report tab: the imports into this course.
if ($view === 'report') {
    $PAGE->set_url(new moodle_url($url, ['view' => 'report']));
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('updatefrom', 'local_templateupdate'));
    echo local_templateupdate_tabs($course->id, 'report');
    echo local_templateupdate_report($course->id);
    echo $OUTPUT->footer();
    exit;
}

// The other course: only one the user may compare with.
$source = choose_course::find($sourceid, $course->id);

// Step 1: find the other course.
if (!$source) {
    $form = new choose_course($url, ['courseid' => $course->id]);
    $form->set_data(['id' => $course->id]);
    if ($form->is_cancelled()) {
        redirect($courseurl);
    }
    if ($data = $form->get_data()) {
        redirect(new moodle_url($url, ['source' => $data->source]));
    }
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('updatefrom', 'local_templateupdate'));
    echo local_templateupdate_tabs($course->id, 'compare');
    echo html_writer::tag('p', get_string('intro', 'local_templateupdate') . ' '
        . html_writer::link(new moodle_url('/local/templateupdate/guide.php', ['id' => $course->id]),
            get_string('guidelink', 'local_templateupdate')));
    $form->display();
    echo $OUTPUT->footer();
    exit;
}

// Step 2: the comparison.
$pageurl = new moodle_url($url, ['source' => $source->id]);
$PAGE->set_url($pageurl);
$similarity = get_config('local_templateupdate', 'similarity');
$similarity = min(100, max(1, $similarity === false || trim($similarity) === '' ? 70 : (int) $similarity));
$comparison = comparer::compare($source->id, $course->id, $similarity);
$canimport = local_templateupdate_can_import($context);
$binon = importer::recycle_bin_on();

if ($canimport && optional_param('import', 0, PARAM_BOOL)) {
    require_sesskey();
    $ticked = optional_param_array('items', [], PARAM_BOOL);
    $tickedsections = optional_param_array('sections', [], PARAM_BOOL);

    // Lock first, then compare again: the comparison above may predate an import that has just
    // finished (the button clicked twice), and importing from it would add the same items again.
    $lock = jobs::lock($course->id);
    if (!$lock) {
        redirect($pageurl, get_string('error_busy', 'local_templateupdate'), null,
            \core\output\notification::NOTIFY_ERROR);
    }
    $comparison = comparer::compare($source->id, $course->id, $similarity);

    // The items both courses have, so new ones can go after them; and each section's order.
    $map = [];
    $order = [];
    foreach ($comparison->rows as $sid => $row) {
        if ($row->target) {
            $map[$sid] = $row->target->cmid;
        }
        $order[$row->source->sectionnum][] = $sid;
    }
    // Sections first, so items go into sections that have their names.
    $items = [];
    foreach ($comparison->sections as $num => $section) {
        if (!empty($tickedsections[$num]) && in_array($section->status, [comparer::MISSING, comparer::RENAMED])) {
            $items[] = (object) ['type' => $section->status === comparer::MISSING ? 'section' : 'rename', 'section' => $num];
        }
    }
    foreach ($comparison->rows as $sid => $row) {
        if (empty($ticked[$sid]) || !in_array($row->status, comparer::IMPORTABLE)) {
            continue;
        }
        $replacing = in_array($row->status, comparer::REPLACING);
        if ($replacing && !$binon) {
            continue;
        }
        $siblings = $order[$row->source->sectionnum];
        $items[] = (object) [
            'cmid' => $sid,
            'section' => $row->source->sectionnum,
            'replace' => $replacing ? $row->target->cmid : null,
            'after' => array_reverse(array_slice($siblings, 0, array_search($sid, $siblings))),
        ];
    }
    if (!$items) {
        $lock->release();
        redirect($pageurl, get_string('error_noitems', 'local_templateupdate'), null,
            \core\output\notification::NOTIFY_ERROR);
    }

    // Run it now, showing each item as it is done. It goes on if the page is closed, so an item is
    // never left copied but not yet in place of the one it replaces.
    core_php_time_limit::raise();
    raise_memory_limit(MEMORY_EXTRA);
    ignore_user_abort(true);
    $runas = local_templateupdate_run_as($course->id, $source->id, $USER->id);
    $job = jobs::start($course->id, $source->id, $USER->id, $items, $runas);

    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('importing', 'local_templateupdate', format_string($source->shortname)));
    echo local_templateupdate_tabs($course->id, 'compare', $source->id);
    // Moodle 5 moved the progress bar into a namespace.
    $barclass = class_exists('\\core\\output\\progress_bar') ? '\\core\\output\\progress_bar' : 'progress_bar';
    $bar = new $barclass('local-templateupdate-progress', 500, true);
    echo html_writer::start_tag('ul', ['class' => 'local-templateupdate-results mt-3']);
    $results = [];
    try {
        $importer = new importer($course->id, $runas ?: (int) $USER->id);
        foreach ($items as $i => $item) {
            $type = $item->type ?? 'item';
            $name = $type === 'item' ? $comparison->rows[$item->cmid]->source->name
                : $comparison->sections[$item->section]->sourcename;
            $bar->update($i, count($items), get_string('importingitem', 'local_templateupdate', $name));
            try {
                if ($type === 'section') {
                    $result = $importer->import_section($item->section, $source->id);
                } else if ($type === 'rename') {
                    $result = $importer->rename_section($item->section, $source->id);
                } else {
                    $result = $importer->import_item($item, $map);
                }
            } catch (\Throwable $e) {
                $result = (object) ['name' => $name, 'error' => $e->getMessage()];
            }
            $results[] = $result;
            jobs::record($job, $results);
            echo html_writer::tag('li', local_templateupdate_result_line($result));
        }
    } catch (\Throwable $e) {
        // This course is gone, or similar: nothing more can be imported.
        $results[] = (object) ['name' => format_string($course->shortname), 'error' => $e->getMessage()];
        echo html_writer::tag('li', local_templateupdate_result_line(end($results)));
    } finally {
        $lock->release();
    }
    jobs::finish($job, $results);
    echo html_writer::end_tag('ul');

    $ok = count(array_filter($results, fn($r) => !isset($r->error)));
    $bar->update_full(100, get_string('importdone', 'local_templateupdate', (object) [
        'items' => $ok, 'failed' => count($results) - $ok,
    ]));
    echo $OUTPUT->notification(get_string('importdone', 'local_templateupdate', (object) [
        'items' => $ok, 'failed' => count($results) - $ok,
    ]), $ok === count($results) ? 'success' : ($ok ? 'warning' : 'error'));
    echo html_writer::div(
        $OUTPUT->single_button($pageurl, get_string('backtocomparison', 'local_templateupdate'), 'get')
        . $OUTPUT->single_button(new moodle_url($url, ['view' => 'report']), get_string('viewreport', 'local_templateupdate'),
            'get', ['primary' => false]),
        'd-flex gap-2 mt-3');
    echo $OUTPUT->footer();
    exit;
}

$badges = [
    comparer::SAME => 'bg-success',
    comparer::DIFFERS => 'bg-warning text-dark',
    comparer::RENAMED => 'bg-info text-dark',
    comparer::MISSING => 'bg-primary',
    comparer::ONLYHERE => 'bg-secondary text-dark',
];

$table = new html_table();
$table->attributes['class'] = 'generaltable local-templateupdate-compare';
$selectall = $canimport ? html_writer::checkbox('selectall', 1, false, '',
    ['id' => 'local-templateupdate-selectall', 'title' => get_string('selectall', 'local_templateupdate')]) : '';
$table->head = [$selectall, format_string($source->shortname), get_string('status', 'local_templateupdate'),
    get_string('thiscourse', 'local_templateupdate')];
$table->colclasses = ['tick', 'source', 'status', 'target'];
foreach ($comparison->sections as $section) {
    $sectionaction = in_array($section->status, [comparer::MISSING, comparer::RENAMED]);
    if (!$section->rows && !$sectionaction) {
        continue;
    }
    // Section names come formatted from get_section_name(). Each course's name on its side.
    $tick = '';
    if ($canimport && $sectionaction) {
        $tick = html_writer::checkbox('sections[' . $section->num . ']', 1, false, '', [
            'class' => 'local-templateupdate-sectiontick', 'data-section' => $section->num,
            'id' => 'local-templateupdate-section-' . $section->num,
        ]);
    }
    $status = '';
    if ($section->status !== comparer::SAME) {
        $status = html_writer::span(get_string('section_' . $section->status, 'local_templateupdate'),
            'badge ' . $badges[$section->status]);
        if ($sectionaction) {
            $status .= html_writer::div(get_string('section_' . $section->status . '_desc', 'local_templateupdate'),
                'small text-muted');
        }
    }
    $headrow = new html_table_row([
        $tick,
        html_writer::tag('strong', $section->sourcename ?? get_string('nothinghere', 'local_templateupdate')),
        $status,
        html_writer::tag('strong', $section->targetname ?? get_string('nothinghere', 'local_templateupdate')),
    ]);
    $headrow->attributes['class'] = 'local-templateupdate-section local-templateupdate-section-' . $section->status;
    $table->data[] = $headrow;

    foreach ($section->rows as $row) {
        $status = html_writer::span(get_string('status_' . $row->status, 'local_templateupdate'), 'badge ' . $badges[$row->status]);
        $note = '';
        if ($row->status === comparer::RENAMED) {
            $note = get_string($row->identical ? 'status_renamed_content' : 'status_renamed_name', 'local_templateupdate',
                $row->target->name);
        } else if (get_string_manager()->string_exists('status_' . $row->status . '_desc', 'local_templateupdate')) {
            $note = get_string('status_' . $row->status . '_desc', 'local_templateupdate');
        }
        $status .= html_writer::div($note, 'small text-muted');

        $tick = '';
        if ($canimport && $row->source && in_array($row->status, comparer::IMPORTABLE)) {
            $attributes = ['class' => 'local-templateupdate-item', 'id' => 'local-templateupdate-item-' . $row->source->cmid,
                'data-section' => $row->source->sectionnum];
            if (in_array($row->status, comparer::REPLACING) && !$binon) {
                $attributes['disabled'] = 'disabled';
            }
            $tick = html_writer::checkbox('items[' . $row->source->cmid . ']', 1, false, '', $attributes);
        }
        $where = $row->source && $row->target && $row->target->sectionnum !== $row->source->sectionnum
            ? get_string('insection', 'local_templateupdate', $row->target->sectionnum) : '';
        $tablerow = new html_table_row([$tick, local_templateupdate_item_cell($row->source), $status,
            local_templateupdate_item_cell($row->target, $where)]);
        $tablerow->attributes['class'] = 'local-templateupdate-' . $row->status;
        $table->data[] = $tablerow;
    }
}

$PAGE->requires->js_amd_inline('
    (function() {
        var all = document.getElementById("local-templateupdate-selectall");
        if (all) {
            all.addEventListener("change", function() {
                document.querySelectorAll("input.local-templateupdate-item:not([disabled]), "
                        + "input.local-templateupdate-sectiontick").forEach(function(box) {
                    box.checked = all.checked;
                });
            });
        }
        // Ticking a section ticks its items: a missing section comes with its content.
        document.querySelectorAll("input.local-templateupdate-sectiontick").forEach(function(tick) {
            tick.addEventListener("change", function() {
                var selector = "input.local-templateupdate-item:not([disabled])[data-section=\"" + tick.dataset.section + "\"]";
                document.querySelectorAll(selector).forEach(function(box) {
                    box.checked = tick.checked;
                });
            });
        });
        var hide = document.getElementById("local-templateupdate-hidesame");
        if (hide) {
            hide.addEventListener("change", function() {
                document.querySelectorAll("tr.local-templateupdate-same").forEach(function(row) {
                    row.hidden = hide.checked;
                });
            });
        }
    })();
');

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('comparewith', 'local_templateupdate', (object) [
    'target' => format_string($course->shortname),
    'source' => format_string($source->shortname),
]));
echo local_templateupdate_tabs($course->id, 'compare', $source->id);
echo html_writer::tag('p', get_string('comparison_intro', 'local_templateupdate', format_string($source->fullname)));
echo html_writer::tag('p', get_string('counts', 'local_templateupdate', (object) $comparison->counts)
    . html_writer::div(get_string('sectioncounts', 'local_templateupdate', (object) $comparison->sectioncounts)),
    ['class' => 'fw-bold']);
if (!$binon && ($comparison->counts[comparer::DIFFERS] || $comparison->counts[comparer::RENAMED])) {
    echo $OUTPUT->notification(get_string('recyclebinoff', 'local_templateupdate'), 'warning');
}
if (!$canimport) {
    echo $OUTPUT->notification(get_string('cantimport', 'local_templateupdate'), 'info');
}
echo html_writer::div(html_writer::checkbox('hidesame', 1, false, get_string('hidesame', 'local_templateupdate'),
    ['id' => 'local-templateupdate-hidesame']), 'mb-2');

if ($canimport) {
    echo html_writer::start_tag('form', ['method' => 'post', 'action' => $pageurl->out(false)]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'import', 'value' => 1]);
}
echo html_writer::div(html_writer::table($table), 'table-responsive');
if ($canimport) {
    echo html_writer::empty_tag('input', ['type' => 'submit', 'class' => 'btn btn-primary',
        'value' => get_string('importselected', 'local_templateupdate')]);
    echo html_writer::end_tag('form');
}
echo html_writer::div(html_writer::link($url, get_string('compareagain', 'local_templateupdate')), 'mt-3');
echo $OUTPUT->footer();
