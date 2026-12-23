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
 * English strings for the Template update plugin.
 *
 * @package    local_templateupdate
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['accessheading'] = 'Access';
$string['accessheading_desc'] = 'Who can compare courses and import is set in the <a href="{$a}">role definitions</a>, under Template update: compare (local/templateupdate:compare, needed in both courses) and import (local/templateupdate:import). The settings below apply to everyone.';
$string['action_added'] = 'Added';
$string['action_replaced'] = 'Replaced (the old one is in the recycle bin)';
$string['action_sectionadded'] = 'Section created, with its name and description';
$string['action_sectionrenamed'] = 'Section renamed';
$string['backtocomparison'] = 'Back to the comparison';
$string['cantimport'] = 'You can compare, but your role can\'t import into this course.';
$string['compare'] = 'Compare';
$string['compareagain'] = 'Compare with another course';
$string['compareheading'] = 'Comparison';
$string['comparewith'] = '{$a->target} compared with {$a->source}';
$string['comparison_intro'] = 'Items of <strong>{$a}</strong> are on the left, this course\'s on the right, section by section. Tick what you want in this course and import it: you\'ll see each item as it is done. Nothing here is deleted, except an item replaced by a newer version, which goes to the course recycle bin.';
$string['counts'] = 'Same: {$a->same} · Differs: {$a->differs} · Possibly renamed: {$a->renamed} · Missing here: {$a->missing} · Only here: {$a->onlyhere}';
$string['error_busy'] = 'Another import into this course is running. Try again when it has finished.';
$string['error_nocourse'] = 'There is no other course with this shortname that you can compare with.';
$string['error_noitems'] = 'Tick at least one item to import.';
$string['error_recyclebin'] = 'The course recycle bin is turned off or can\'t keep activities, so the item here can\'t be replaced safely.';
$string['error_replacegone'] = 'The item it was going to replace is no longer in this course.';
$string['error_restore'] = 'The item could not be copied: {$a}';
$string['error_sectionexists'] = 'This course has that section already.';
$string['fromcourse'] = 'From';
$string['guide'] = 'How to update a course from another one';
$string['guide_admin'] = 'For site administrators';
$string['guide_admin_intro'] = 'Settings are in <a href="{$a}">Site administration › Plugins › Local plugins › Template update</a>.';
$string['guide_admin_permissions'] = 'Who can compare and import is set for each role in <strong>Site administration › Users › Permissions › Define roles</strong>, under Template update.';
$string['guide_admin_recyclebin'] = 'Items can only be replaced while the course recycle bin is on (<strong>Site administration › Plugins › Admin tools › Recycle bin</strong>) and automated backups include activities (<strong>Site administration › Courses › Backups › Automated backup setup</strong>): the bin keeps nothing otherwise.';
$string['guide_admin_similarity'] = '<strong>Similar names</strong> sets how similar two names must be, in percent, for an item to show as possibly renamed.';
$string['guide_direction_label'] = 'Which way content goes';
$string['guide_direction_other'] = 'The other course';
$string['guide_direction_other_desc'] = 'The one you choose in step 2. Nothing in it changes.';
$string['guide_direction_this'] = 'This course';
$string['guide_direction_this_desc'] = 'Where you opened it. Ticked items are added here, or replace the ones here.';
$string['guide_faq'] = 'Good to know';
$string['guide_faq_notcompared_a'] = 'Course settings, blocks, the gradebook setup, and the descriptions of sections both courses have.';
$string['guide_faq_notcompared_q'] = 'What isn\'t compared?';
$string['guide_faq_quizzes_a'] = 'When Quiz import is installed, quizzes are copied through it: they bring only the questions they use, and reuse the questions this course already has.';
$string['guide_faq_quizzes_q'] = 'What about quizzes and their questions?';
$string['guide_faq_renamed_a'] = 'It has no match by name, but this course has an item of the same type in the same section with the same content or a similar name. Check the item it matches before importing: importing replaces it.';
$string['guide_faq_renamed_q'] = 'Why is an item "possibly renamed"?';
$string['guide_faq_replaced_a'] = 'Yes. Replaced items go to the course recycle bin (More › Recycle bin), where you can restore them. If your site\'s recycle bin is off, items that differ can\'t be replaced: only added.';
$string['guide_faq_replaced_q'] = 'Can I get back an item that was replaced?';
$string['guide_faq_same_a'] = 'Same type and name, and the same content: the item\'s settings and text, its files, and the parts some activities keep elsewhere (book chapters, lesson pages, choice options, feedback questions, database fields, the questions a quiz uses, what is in a subsection). Student work, ids and dates are left out, since they always differ between courses: an assignment with another due date still counts as the same.';
$string['guide_faq_same_q'] = 'How does it decide that two items are the same?';
$string['guide_faq_sections_a'] = 'A section the other course has and this one doesn\'t can be imported with its name and description. A section whose name differs can be renamed. The descriptions of sections both courses have are not compared.';
$string['guide_faq_sections_q'] = 'What about sections?';
$string['guide_faq_students_a'] = 'Items are copied without student data. When an item is replaced, its submissions, attempts and posts stay with the old item in the recycle bin. Think twice before replacing items in a live course that students have already worked on.';
$string['guide_faq_students_q'] = 'What happens to student work?';
$string['guide_faq_where_a'] = 'An item that replaces another takes its place. A new item goes into the section with the same number, after the item it follows in the other course (or at the top of the section). Sections are matched by their number.';
$string['guide_faq_where_q'] = 'Where do imported items go?';
$string['guide_faq_who_a'] = 'People whose role can compare courses, in both courses: editing teachers and managers, unless your site changed it. Importing needs its own permission, which they also have unless your site changed it.';
$string['guide_faq_who_q'] = 'Who can use it?';
$string['guide_flow1'] = 'Open Update from another course, in this course\'s More menu';
$string['guide_flow2'] = 'Find the other course by its shortname or name';
$string['guide_flow3'] = 'Read the comparison: each item has a label';
$string['guide_flow4'] = 'Tick what you want and import it';
$string['guide_flow5'] = 'Check the result, now or later in the Report tab';
$string['guide_glance'] = 'At a glance';
$string['guide_importing'] = 'If you import it';
$string['guide_intro'] = 'Template update compares this course with another one, side by side, and brings into this course what it is missing or what changed. Use it to keep a template and the courses made from it in step.';
$string['guide_items_title'] = 'Activities and resources';
$string['guide_label'] = 'Label';
$string['guide_label_differs'] = 'Both courses have it, with the same name, but its content changed: its text, settings, files or questions.';
$string['guide_label_differs_import'] = 'The other course\'s version replaces the one here. The one here goes to the course recycle bin.';
$string['guide_label_missing'] = 'This course doesn\'t have it.';
$string['guide_label_missing_import'] = 'It is added to the same section, after the item it follows in the other course.';
$string['guide_label_onlyhere'] = 'Only this course has it.';
$string['guide_label_onlyhere_import'] = 'Nothing: it stays as it is. Nothing here is ever deleted, except items that are replaced.';
$string['guide_label_renamed'] = 'Probably the same item under another name: in the same section, with the same content or a similar name. The comparison says which item here it matches.';
$string['guide_label_renamed_import'] = 'It replaces the item it matches. That item goes to the course recycle bin.';
$string['guide_label_same'] = 'Same type, name and content in both courses.';
$string['guide_label_same_import'] = 'Nothing to import.';
$string['guide_label_sectionmissing'] = 'The other course has a section this one doesn\'t.';
$string['guide_label_sectionmissing_import'] = 'The section is created with its name, description and the description\'s images. Ticking it ticks its items too.';
$string['guide_label_sectionrenamed'] = 'Both courses have the section, with different names.';
$string['guide_label_sectionrenamed_import'] = 'This course\'s section takes the other course\'s name.';
$string['guide_means'] = 'What it means';
$string['guide_sections_title'] = 'Sections';
$string['guide_start'] = 'Start comparing';
$string['guide_step1'] = 'In the course that should receive the content, go to <strong>More › Update from another course</strong>. Content always comes into the course you are in:';
$string['guide_step1_both'] = 'It works both ways. To bring a live course\'s improvements back into its template, open it in the template and choose the live course. To update a live course from its template, open it in the live course and choose the template.';
$string['guide_step1_title'] = 'Open it in the course you want to update';
$string['guide_step2'] = 'Type part of the other course\'s shortname or name, choose it from the list, and click <strong>Compare</strong>. Only courses where your role can compare courses are listed.';
$string['guide_step2_title'] = 'Find the other course';
$string['guide_step3'] = 'The other course\'s items are on the left and this course\'s on the right, section by section. Items are matched by their type and name, and their content is compared. Each item of the other course gets a label:';
$string['guide_step3_highlight'] = 'Rows with something to import are lightly shaded in their label\'s colour, so differences stand out. Rows that are the same stay plain.';
$string['guide_step3_same'] = 'The counts above the table add it up: how many items are the same, differ, are possibly renamed, missing here or only here, and how many sections are missing or named differently.';
$string['guide_step3_title'] = 'Read the comparison';
$string['guide_step4'] = 'Tick the items and sections to bring into this course, and click <strong>Import selected items</strong>.';
$string['guide_step4_hide'] = '<strong>Hide items that are the same</strong> leaves only the differences.';
$string['guide_step4_run'] = 'The import runs while you watch: a progress bar shows each item as it is done, with a link to it, then a summary. Sections come first, so items land in sections that have their names.';
$string['guide_step4_section'] = 'Ticking a section that is missing here ticks the items in it too. You can untick the ones you don\'t want.';
$string['guide_step4_selectall'] = 'The box at the top of the table ticks everything that can be imported.';
$string['guide_step4_title'] = 'Tick what you want and import it';
$string['guide_step5'] = '<strong>Back to the comparison</strong> compares the courses again: what you imported now shows as Same. The <strong>Report</strong> tab lists every import into this course: who made it, from which course, and what happened to each item.';
$string['guide_step5_title'] = 'Check the result';
$string['guide_steps'] = 'Step by step';
$string['guidelink'] = 'New here? Read the guide.';
$string['hidden'] = 'hidden';
$string['hidesame'] = 'Hide items that are the same';
$string['importdone'] = 'Finished: {$a->items} item(s) imported, {$a->failed} failed.';
$string['importing'] = 'Importing from {$a}';
$string['importingitem'] = 'Importing {$a}';
$string['importselected'] = 'Import selected items';
$string['insection'] = 'In section {$a} here';
$string['intro'] = 'Compare this course with another one, side by side, and bring into this course what it is missing or what changed. Find the other course by its shortname or name: for example, run this in a template and choose a live course, or the other way around.';
$string['items'] = 'Items';
$string['noimports'] = 'Nothing has been imported into this course yet.';
$string['nothinghere'] = '—';
$string['othercourse'] = 'Other course';
$string['othercourse_help'] = 'Type part of the other course\'s shortname or name, and choose it from the list. Only courses where your role can compare courses are listed. Content comes from that course into this one.';
$string['othercourse_search'] = 'Search by shortname or name';
$string['pluginname'] = 'Template update';
$string['privacy:metadata:jobs'] = 'Each import from another course, with who started it.';
$string['privacy:metadata:jobs:courseid'] = 'The course the content was imported into.';
$string['privacy:metadata:jobs:runasid'] = 'The user the copy ran as, when the importer lacked Moodle\'s own backup and restore permissions.';
$string['privacy:metadata:jobs:sourcecourseid'] = 'The course the content came from.';
$string['privacy:metadata:jobs:status'] = 'Whether the import is running, done or failed.';
$string['privacy:metadata:jobs:timecreated'] = 'When the import was started.';
$string['privacy:metadata:jobs:userid'] = 'The user who started the import.';
$string['recyclebinoff'] = 'The course recycle bin is turned off on this site, or can\'t keep activities, so items that differ can\'t be replaced: the old version would be lost. Ask your site administrator to turn on the recycle bin (Site administration > Plugins > Admin tools > Recycle bin) and to include activities in automated backups, which the bin needs.';
$string['report_intro'] = 'Every import into this course: who made it, from which course, and what happened to each item. Replaced items are in the course recycle bin.';
$string['section'] = 'Section {$a}';
$string['section_missing'] = 'Section missing here';
$string['section_missing_desc'] = 'Importing creates it with its name and description. Ticking it ticks its items too.';
$string['section_onlyhere'] = 'Only here';
$string['section_renamed'] = 'Name differs';
$string['section_renamed_desc'] = 'Importing renames this course\'s section to the other course\'s name.';
$string['sectioncounts'] = 'Sections: {$a->missing} missing here · {$a->renamed} with a different name';
$string['selectall'] = 'Select all';
$string['settings_enabled'] = 'Enable template update';
$string['settings_enabled_desc'] = 'Show "Update from another course" in the course menu to people whose role can compare courses (local/templateupdate:compare).';
$string['settings_similarity'] = 'Similar names';
$string['settings_similarity_desc'] = 'How similar two names in the same section must be, in percent, for an item to show as possibly renamed. Items in the same section with identical content always do.';
$string['status'] = 'Status';
$string['status_differs'] = 'Differs';
$string['status_differs_desc'] = 'Importing replaces the one here; it goes to the recycle bin.';
$string['status_done'] = 'Done';
$string['status_failed'] = 'Failed';
$string['status_interrupted'] = 'Stopped before the end';
$string['status_missing'] = 'Missing here';
$string['status_missing_desc'] = 'Importing adds it to this section.';
$string['status_onlyhere'] = 'Only here';
$string['status_onlyhere_desc'] = 'Kept as it is.';
$string['status_renamed'] = 'Possibly renamed';
$string['status_renamed_content'] = 'Same content as "{$a}" here. Importing replaces it; it goes to the recycle bin.';
$string['status_renamed_name'] = 'Probably "{$a}" here, renamed. Importing replaces it; it goes to the recycle bin.';
$string['status_running'] = 'Running';
$string['status_same'] = 'Same';
$string['tab_compare'] = 'Compare';
$string['tab_guide'] = 'Guide';
$string['tab_report'] = 'Report';
$string['templateupdate:compare'] = 'Compare a course with another one';
$string['templateupdate:import'] = 'Import items from another course';
$string['thiscourse'] = 'This course';
$string['updatefrom'] = 'Update from another course';
$string['viewreport'] = 'See the report';
$string['warning_availability'] = 'Its access restrictions depend on an activity or grade that didn\'t come with it, so nobody can meet them. Edit its settings to fix or remove them.';
$string['when'] = 'When';
