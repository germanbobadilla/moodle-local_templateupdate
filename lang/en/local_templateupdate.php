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
$string['cantimport'] = 'You can compare, but your role can\'t import into this course.';
$string['compare'] = 'Compare';
$string['compareagain'] = 'Compare with another course';
$string['compareheading'] = 'Comparison';
$string['comparewith'] = '{$a->target} compared with {$a->source}';
$string['comparison_intro'] = 'Items of <strong>{$a}</strong> are on the left, this course\'s on the right, section by section. Tick what you want in this course and import it. Nothing here is deleted, except an item replaced by a newer version, which goes to the course recycle bin.';
$string['counts'] = 'Same: {$a->same} · Differs: {$a->differs} · Possibly renamed: {$a->renamed} · Missing here: {$a->missing} · Only here: {$a->onlyhere}';
$string['error_nocourse'] = 'There is no other course with this shortname that you can compare with.';
$string['error_noitems'] = 'Tick at least one item to import.';
$string['error_recyclebin'] = 'The course recycle bin is turned off, so the item here can\'t be replaced safely.';
$string['error_replacegone'] = 'The item it was going to replace is no longer in this course.';
$string['error_restore'] = 'The item could not be copied: {$a}';
$string['fromcourse'] = 'From';
$string['hidden'] = 'hidden';
$string['hidesame'] = 'Hide items that are the same';
$string['importselected'] = 'Import selected items';
$string['insection'] = 'In section {$a} here';
$string['intro'] = 'Compare this course with another one, side by side, and bring into this course what it is missing or what changed. Enter the other course\'s shortname: for example, run this in a template and enter a live course, or the other way around.';
$string['items'] = 'Items';
$string['message_body'] = 'Your import into {$a->course} finished: {$a->items} item(s) imported, {$a->failed} failed. See the results: {$a->url}';
$string['message_subject'] = 'Import into {$a->course} finished';
$string['messageprovider:importfinished'] = 'An import from another course finished';
$string['nothinghere'] = '—';
$string['othercourse'] = 'Other course\'s shortname';
$string['othercourse_help'] = 'The shortname of the course to compare with, as in its settings. Content comes from that course into this one.';
$string['pluginname'] = 'Template update';
$string['privacy:metadata:core_message'] = 'The plugin notifies the user who started an import when it finishes.';
$string['privacy:metadata:jobs'] = 'Each import from another course, run in the background, with who started it.';
$string['privacy:metadata:jobs:courseid'] = 'The course the content was imported into.';
$string['privacy:metadata:jobs:sourcecourseid'] = 'The course the content came from.';
$string['privacy:metadata:jobs:status'] = 'Whether the import is queued, running, done or failed.';
$string['privacy:metadata:jobs:timecreated'] = 'When the import was started.';
$string['privacy:metadata:jobs:userid'] = 'The user who started the import.';
$string['queued'] = 'Your import of {$a} item(s) is queued. It runs in the background: you can leave this page, and you\'ll get a notification when it\'s done.';
$string['recentimports'] = 'Recent imports into this course';
$string['recyclebinoff'] = 'The course recycle bin is turned off on this site, so items that differ can\'t be replaced: the old version would be lost. Ask your site administrator to turn on the recycle bin (Site administration > Plugins > Admin tools > Recycle bin).';
$string['refresh'] = 'Refresh';
$string['section'] = 'Section {$a}';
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
$string['status_missing'] = 'Missing here';
$string['status_missing_desc'] = 'Importing adds it to this section.';
$string['status_onlyhere'] = 'Only here';
$string['status_onlyhere_desc'] = 'Kept as it is.';
$string['status_queued'] = 'Queued';
$string['status_renamed'] = 'Possibly renamed';
$string['status_renamed_content'] = 'Same content as "{$a}" here. Importing replaces it; it goes to the recycle bin.';
$string['status_renamed_name'] = 'Probably "{$a}" here, renamed. Importing replaces it; it goes to the recycle bin.';
$string['status_running'] = 'Running';
$string['status_same'] = 'Same';
$string['task_importitems'] = 'Import items from another course';
$string['templateupdate:compare'] = 'Compare a course with another one';
$string['templateupdate:import'] = 'Import items from another course';
$string['thiscourse'] = 'This course';
$string['updatefrom'] = 'Update from another course';
$string['when'] = 'When';
