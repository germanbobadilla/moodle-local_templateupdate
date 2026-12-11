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
 * Step 1: the course to compare with, searched by shortname or name.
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
        // Searches the courses by shortname, name or ID number, as the user types; only those where
        // the user may compare.
        $mform->addElement('course', 'source', get_string('othercourse', 'local_templateupdate'), [
            'multiple' => false,
            'exclude' => [$this->_customdata['courseid'], SITEID],
            'requiredcapabilities' => ['local/templateupdate:compare'],
            'noselectionstring' => get_string('othercourse_search', 'local_templateupdate'),
        ]);
        $mform->addRule('source', null, 'required', null, 'client');
        $mform->addHelpButton('source', 'othercourse', 'local_templateupdate');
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
        if (!self::find((int) ($data['source'] ?? 0), (int) $data['id'])) {
            $errors['source'] = get_string('error_nocourse', 'local_templateupdate');
        }
        return $errors;
    }

    /**
     * The other course, when the user may compare this course with it.
     *
     * @param int $sourceid
     * @param int $courseid This course.
     * @return \stdClass|null
     */
    public static function find(int $sourceid, int $courseid): ?\stdClass {
        global $DB;
        $course = $sourceid ? $DB->get_record('course', ['id' => $sourceid]) : null;
        if (!$course || $course->id == $courseid || $course->id == SITEID) {
            return null;
        }
        return local_templateupdate_can_compare(\context_course::instance($course->id)) ? $course : null;
    }
}
