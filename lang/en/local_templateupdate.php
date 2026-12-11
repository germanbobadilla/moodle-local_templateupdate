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
$string['error_recyclebin'] = 'The course recycle bin is turned off, so the item here can\'t be replaced safely.';
$string['error_replacegone'] = 'The item it was going to replace is no longer in this course.';
$string['error_restore'] = 'The item could not be copied: {$a}';
$string['error_sectionexists'] = 'This course has that section already.';
$string['fromcourse'] = 'From';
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
$string['privacy:metadata:jobs'] = 'Each import from another course, run in the background, with who started it.';
$string['privacy:metadata:jobs:courseid'] = 'The course the content was imported into.';
$string['privacy:metadata:jobs:sourcecourseid'] = 'The course the content came from.';
$string['privacy:metadata:jobs:status'] = 'Whether the import is queued, running, done or failed.';
$string['privacy:metadata:jobs:timecreated'] = 'When the import was started.';
$string['privacy:metadata:jobs:userid'] = 'The user who started the import.';
$string['recyclebinoff'] = 'The course recycle bin is turned off on this site, so items that differ can\'t be replaced: the old version would be lost. Ask your site administrator to turn on the recycle bin (Site administration > Plugins > Admin tools > Recycle bin).';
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
$string['settings_similarity_desc'] = 'How similar two names in the same section must be, in percent, for an item to show as possibly renamed. Items with identical content always do, wherever they are.';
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
$string['tab_report'] = 'Report';
$string['templateupdate:compare'] = 'Compare a course with another one';
$string['templateupdate:import'] = 'Import items from another course';
$string['thiscourse'] = 'This course';
$string['updatefrom'] = 'Update from another course';
$string['viewreport'] = 'See the report';
$string['when'] = 'When';
