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
 * Library functions for the Template update plugin.
 *
 * @package    local_templateupdate
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Add "Update from another course" to the course's More menu for users who may compare.
 *
 * @param navigation_node $navigation The course administration node.
 * @param stdClass $course
 * @param context $context The course context.
 */
function local_templateupdate_extend_navigation_course(navigation_node $navigation, stdClass $course, context $context): void {
    if ($course->id == SITEID || !local_templateupdate_can_compare($context)) {
        return;
    }
    $navigation->add(
        get_string('updatefrom', 'local_templateupdate'),
        new moodle_url('/local/templateupdate/index.php', ['id' => $course->id]),
        navigation_node::TYPE_SETTING,
        null,
        'local_templateupdate',
        new pix_icon('i/import', '')
    );
}

/**
 * Whether the plugin is enabled and the user may compare this course with others.
 *
 * @param context $context A course context.
 * @param int|null $userid Defaults to the current user.
 * @return bool
 */
function local_templateupdate_can_compare(context $context, ?int $userid = null): bool {
    return get_config('local_templateupdate', 'enabled')
        && has_capability('local/templateupdate:compare', $context, $userid);
}

/**
 * Whether the user may import into this course.
 *
 * @param context $context A course context.
 * @param int|null $userid Defaults to the current user.
 * @return bool
 */
function local_templateupdate_can_import(context $context, ?int $userid = null): bool {
    return local_templateupdate_can_compare($context, $userid)
        && has_capability('local/templateupdate:import', $context, $userid);
}

/**
 * Who backup and restore run as: the importer when they have Moodle's own permissions for it,
 * otherwise the main site administrator.
 *
 * @param int $courseid This course, where content goes.
 * @param int $sourcecourseid
 * @param int $userid The importer.
 * @return int|null The user to run as, or null to run as the importer.
 */
function local_templateupdate_run_as(int $courseid, int $sourcecourseid, int $userid): ?int {
    $target = context_course::instance($courseid);
    $source = context_course::instance($sourcecourseid);
    $allowed = has_all_capabilities(['moodle/restore:restoretargetimport', 'moodle/course:manageactivities',
            'moodle/question:add', 'moodle/question:managecategory'], $target, $userid)
        && has_capability('moodle/backup:backuptargetimport', $source, $userid);
    return $allowed ? null : (int) get_admin()->id;
}

/**
 * One item's cell: icon, name (linked) and type.
 *
 * @param stdClass|null $item
 * @param string $extra More text under it.
 * @return string HTML
 */
function local_templateupdate_item_cell(?stdClass $item, string $extra = ''): string {
    if (!$item) {
        return html_writer::span(get_string('nothinghere', 'local_templateupdate'), 'text-muted');
    }
    $icon = html_writer::empty_tag('img', ['src' => $item->icon, 'alt' => '', 'class' => 'icon me-1']);
    $name = $item->url ? html_writer::link($item->url, $item->name) : $item->name;
    $type = $item->modfullname . ($item->visible ? '' : ' · ' . get_string('hidden', 'local_templateupdate'));
    return $icon . $name . html_writer::div($type, 'small text-muted') . ($extra !== '' ? html_writer::div($extra, 'small') : '');
}

/**
 * The plugin's tabs: Compare, Report and Guide.
 *
 * @param int $courseid
 * @param string $current compare, report or guide
 * @param int|null $sourceid The course being compared with, kept on the Compare tab.
 * @return string HTML
 */
function local_templateupdate_tabs(int $courseid, string $current, ?int $sourceid = null): string {
    global $OUTPUT;
    $compare = new moodle_url('/local/templateupdate/index.php', ['id' => $courseid] + ($sourceid ? ['source' => $sourceid] : []));
    $report = new moodle_url('/local/templateupdate/index.php', ['id' => $courseid, 'view' => 'report']);
    return $OUTPUT->tabtree([
        new tabobject('compare', $compare, get_string('tab_compare', 'local_templateupdate')),
        new tabobject('report', $report, get_string('tab_report', 'local_templateupdate')),
        new tabobject('guide', new moodle_url('/local/templateupdate/guide.php', ['id' => $courseid]),
            get_string('tab_guide', 'local_templateupdate')),
    ], $current);
}

/**
 * One item's result: linked to the new item, with what happened, or the error.
 *
 * @param stdClass $result From importer::import_item(), or name and error.
 * @return string HTML
 */
function local_templateupdate_result_line(stdClass $result): string {
    if (isset($result->error)) {
        // Names are saved formatted; format_string() leaves their entities alone.
        return html_writer::span(format_string($result->name), 'fw-bold') . ': '
            . html_writer::span(s($result->error), 'text-danger');
    }
    if (($result->type ?? '') === 'section') {
        return html_writer::link(new moodle_url('/course/view.php', ['id' => $result->courseid], 'section-' . $result->section),
            format_string($result->name)) . ': ' . get_string('action_' . $result->action, 'local_templateupdate');
    }
    $line = html_writer::link(new moodle_url('/mod/' . $result->modname . '/view.php', ['id' => $result->cmid]),
        format_string($result->name)) . ': ' . get_string('action_' . $result->action, 'local_templateupdate');
    if (!empty($result->warnings)) {
        $line .= html_writer::alist(array_map('s', $result->warnings), ['class' => 'text-warning small']);
    }
    return $line;
}

/**
 * The Report tab: the imports into a course, who made them, from where, and what each item did.
 *
 * @param int $courseid
 * @return string HTML
 */
function local_templateupdate_report(int $courseid): string {
    global $DB, $OUTPUT;
    $jobs = \local_templateupdate\local\jobs::for_course($courseid);
    $out = html_writer::tag('p', get_string('report_intro', 'local_templateupdate'));
    if (!$jobs) {
        return $out . $OUTPUT->notification(get_string('noimports', 'local_templateupdate'), 'info');
    }
    $table = new html_table();
    $table->attributes['class'] = 'generaltable local-templateupdate-report';
    $table->head = [
        get_string('when', 'local_templateupdate'),
        get_string('fromcourse', 'local_templateupdate'),
        get_string('items', 'local_templateupdate'),
        get_string('status', 'local_templateupdate'),
    ];
    foreach ($jobs as $job) {
        $user = core_user::get_user($job->userid);
        $when = userdate($job->timecreated, get_string('strftimedatetimeshort', 'langconfig'))
            . html_writer::div($user ? fullname($user) : '', 'text-muted small');
        $source = $DB->get_record('course', ['id' => $job->sourcecourseid], 'id, shortname, fullname');
        $from = $source ? html_writer::link(new moodle_url('/local/templateupdate/index.php',
            ['id' => $courseid, 'source' => $source->id]), format_string($source->shortname))
            . html_writer::div(format_string($source->fullname), 'text-muted small') : '';
        // Version 0.1.0 saved {items, map}; later versions the list of items.
        $items = json_decode($job->items);
        $count = count(is_array($items) ? $items : (array) ($items->items ?? []));

        $status = \local_templateupdate\local\jobs::interrupted($job) ? 'interrupted' : $job->status;
        $badge = ['running' => 'bg-info text-dark', 'done' => 'bg-success', 'failed' => 'bg-danger',
            'interrupted' => 'bg-warning text-dark'][$status] ?? 'bg-secondary';
        $cell = html_writer::span(get_string('status_' . $status, 'local_templateupdate'), 'badge ' . $badge);
        $results = array_map('local_templateupdate_result_line', json_decode((string) $job->results) ?: []);
        if ($results) {
            $cell .= html_writer::alist($results, ['class' => 'small mb-0 mt-1']);
        }
        $table->data[] = [$when, $from, $count, $cell];
    }
    return $out . html_writer::div(html_writer::table($table), 'table-responsive');
}
