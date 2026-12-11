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
 * Site settings for the Template update plugin. Who can compare and import is set in the role
 * definitions; these settings apply to everyone.
 *
 * @package    local_templateupdate
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $settings = new admin_settingpage('local_templateupdate', get_string('pluginname', 'local_templateupdate'));
    $ADMIN->add('localplugins', $settings);

    if ($ADMIN->fulltree) {
        $settings->add(new admin_setting_heading(
            'local_templateupdate/accessheading',
            get_string('accessheading', 'local_templateupdate'),
            get_string('accessheading_desc', 'local_templateupdate', (new moodle_url('/admin/roles/manage.php'))->out())
        ));
        $settings->add(new admin_setting_configcheckbox(
            'local_templateupdate/enabled',
            get_string('settings_enabled', 'local_templateupdate'),
            get_string('settings_enabled_desc', 'local_templateupdate'),
            1
        ));

        $settings->add(new admin_setting_heading(
            'local_templateupdate/compareheading',
            get_string('compareheading', 'local_templateupdate'),
            ''
        ));
        $settings->add(new admin_setting_configtext(
            'local_templateupdate/similarity',
            get_string('settings_similarity', 'local_templateupdate'),
            get_string('settings_similarity_desc', 'local_templateupdate'),
            70,
            PARAM_INT
        ));
    }
}
