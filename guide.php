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
 * How to update a course from another one: the steps, what each label in the comparison means,
 * and the questions people ask.
 *
 * @package    local_templateupdate
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

$courseid = required_param('id', PARAM_INT);
$course = get_course($courseid);
$context = context_course::instance($course->id);
require_login($course);
if (!local_templateupdate_can_compare($context)) {
    throw new required_capability_exception($context, 'local/templateupdate:compare', 'nopermissions', '');
}

$PAGE->set_url(new moodle_url('/local/templateupdate/guide.php', ['id' => $course->id]));
$PAGE->set_context($context);
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('guide', 'local_templateupdate') . ': ' . $course->shortname);
$PAGE->set_heading($course->fullname);
$compareurl = new moodle_url('/local/templateupdate/index.php', ['id' => $course->id]);

$str = fn(string $id, $a = null) => get_string('guide_' . $id, 'local_templateupdate', $a);

// One numbered step of the guide; $body is HTML.
$step = function(int $number, string $title, string $body): string {
    return html_writer::tag('section',
        html_writer::div(html_writer::span($number, 'ltu-num', ['aria-hidden' => 'true'])
            . html_writer::tag('h3', $title, ['class' => 'h4 mb-0']), 'ltu-step-head')
        . html_writer::div($body, 'ltu-step-body'),
        ['class' => 'ltu-step', 'id' => 'step' . $number]);
};

// A row of the labels table: the label as it shows in the comparison, what it means, what
// importing does. Highlighted like the comparison's rows.
$label = function(string $status, string $badge, string $text, string $class = '') use ($str): html_table_row {
    $row = new html_table_row([
        html_writer::span(get_string($text, 'local_templateupdate'), 'badge ' . $badge),
        $str('label_' . $status),
        $str('label_' . $status . '_import'),
    ]);
    $row->attributes['class'] = $class;
    return $row;
};

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('updatefrom', 'local_templateupdate'));
echo local_templateupdate_tabs($course->id, 'guide');
echo html_writer::start_div('local-templateupdate-guide');
echo html_writer::tag('p', $str('intro'), ['class' => 'lead']);

// The whole process at a glance.
$flow = '';
foreach (['flow1', 'flow2', 'flow3', 'flow4', 'flow5'] as $i => $key) {
    $flow .= html_writer::tag('li', html_writer::span($i + 1, 'ltu-num') . html_writer::span($str($key)));
}
echo html_writer::tag('h2', $str('glance'), ['class' => 'h5 mt-4']);
echo html_writer::tag('ol', $flow, ['class' => 'ltu-flow']);
$startbutton = html_writer::link($compareurl, $str('start'), ['class' => 'btn btn-primary']);
echo html_writer::div($startbutton, 'mb-4');

// Step by step.
echo html_writer::tag('h2', $str('steps'), ['class' => 'h5 mt-5']);

// Step 1, with which way content goes.
$direction = html_writer::div(
    html_writer::div(html_writer::tag('strong', $str('direction_other')) . html_writer::div($str('direction_other_desc'),
        'small text-muted'), 'ltu-card')
    . html_writer::div('→', 'ltu-arrow', ['aria-hidden' => 'true'])
    . html_writer::div(html_writer::tag('strong', $str('direction_this')) . html_writer::div($str('direction_this_desc'),
        'small text-muted'), 'ltu-card ltu-this'),
    'ltu-direction', ['role' => 'group', 'aria-label' => $str('direction_label')]);
echo $step(1, $str('step1_title'), html_writer::tag('p', $str('step1')) . $direction
    . html_writer::tag('p', $str('step1_both'), ['class' => 'mt-3']));

echo $step(2, $str('step2_title'), html_writer::tag('p', $str('step2')));

// Step 3: what each label means.
$items = new html_table();
$items->attributes['class'] = 'generaltable local-templateupdate-compare ltu-labels';
$items->head = [$str('label'), $str('means'), $str('importing')];
$items->data = [
    $label('same', 'bg-success', 'status_same', 'local-templateupdate-same'),
    $label('differs', 'bg-warning text-dark', 'status_differs', 'local-templateupdate-differs'),
    $label('renamed', 'bg-info text-dark', 'status_renamed', 'local-templateupdate-renamed'),
    $label('missing', 'bg-primary', 'status_missing', 'local-templateupdate-missing'),
    $label('onlyhere', 'bg-secondary text-dark', 'status_onlyhere', 'local-templateupdate-onlyhere'),
];
$sections = new html_table();
$sections->attributes['class'] = 'generaltable local-templateupdate-compare ltu-labels';
$sections->head = [$str('label'), $str('means'), $str('importing')];
$sections->data = [
    $label('sectionmissing', 'bg-primary', 'section_missing', 'local-templateupdate-section local-templateupdate-section-missing'),
    $label('sectionrenamed', 'bg-info text-dark', 'section_renamed',
        'local-templateupdate-section local-templateupdate-section-renamed'),
];
echo $step(3, $str('step3_title'),
    html_writer::tag('p', $str('step3'))
    . html_writer::tag('h4', $str('items_title'), ['class' => 'h6 mt-3'])
    . html_writer::div(html_writer::table($items), 'table-responsive')
    . html_writer::tag('h4', $str('sections_title'), ['class' => 'h6 mt-3'])
    . html_writer::div(html_writer::table($sections), 'table-responsive')
    . html_writer::tag('p', $str('step3_highlight'), ['class' => 'small text-muted'])
    . html_writer::tag('p', $str('step3_same')));

echo $step(4, $str('step4_title'),
    html_writer::tag('p', $str('step4'))
    . html_writer::alist([$str('step4_selectall'), $str('step4_section'), $str('step4_hide')])
    . html_writer::tag('p', $str('step4_run')));

echo $step(5, $str('step5_title'), html_writer::tag('p', $str('step5')));

// Questions people ask.
echo html_writer::tag('h2', $str('faq'), ['class' => 'h5 mt-5']);
foreach (['replaced', 'students', 'same', 'renamed', 'where', 'sections', 'quizzes', 'notcompared', 'who'] as $key) {
    echo html_writer::tag('details',
        html_writer::tag('summary', $str('faq_' . $key . '_q'))
        . html_writer::div($str('faq_' . $key . '_a'), 'mt-2'),
        ['class' => 'ltu-faq']);
}

// For administrators.
if (has_capability('moodle/site:config', context_system::instance())) {
    echo html_writer::tag('h2', $str('admin'), ['class' => 'h5 mt-5']);
    $settingsurl = new moodle_url('/admin/settings.php', ['section' => 'local_templateupdate']);
    echo html_writer::tag('p', $str('admin_intro', $settingsurl->out()));
    echo html_writer::alist([$str('admin_permissions'), $str('admin_similarity'), $str('admin_recyclebin')]);
}

echo html_writer::div($startbutton, 'mt-4');
echo html_writer::end_div();
echo $OUTPUT->footer();
