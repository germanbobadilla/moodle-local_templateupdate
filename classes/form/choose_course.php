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

namespace local_templateupdate\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Step 1: the shortname of the course to compare with.
 *
 * @package    local_templateupdate
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class choose_course extends \moodleform {

    /**
     * Form definition.
     */
    protected function definition() {
        $mform = $this->_form;
        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);
        $mform->addElement('text', 'shortname', get_string('othercourse', 'local_templateupdate'), ['size' => 40]);
        $mform->setType('shortname', PARAM_TEXT);
        $mform->addRule('shortname', null, 'required', null, 'client');
        $mform->addHelpButton('shortname', 'othercourse', 'local_templateupdate');
        $this->add_action_buttons(true, get_string('compare', 'local_templateupdate'));
    }

    /**
     * The course must exist, not be this one, and the user must be able to compare there. The
     * same message covers all three, so the form doesn't tell which courses exist.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (!self::find(trim($data['shortname']), (int) $data['id'])) {
            $errors['shortname'] = get_string('error_nocourse', 'local_templateupdate');
        }
        return $errors;
    }

    /**
     * The course with this shortname, when the user may compare this course with it.
     *
     * @param string $shortname
     * @param int $courseid This course.
     * @return \stdClass|null
     */
    public static function find(string $shortname, int $courseid): ?\stdClass {
        global $DB;
        $course = $DB->get_record('course', ['shortname' => $shortname]);
        if (!$course || $course->id == $courseid || $course->id == SITEID) {
            return null;
        }
        return local_templateupdate_can_compare(\context_course::instance($course->id)) ? $course : null;
    }
}
