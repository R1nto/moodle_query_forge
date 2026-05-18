<?php
// mod_sqlarena/mod_form.php
defined('MOODLE_INTERNAL') || die();
require_once($CFG->dirroot . '/course/moodleform_mod.php');

class mod_sqlarena_mod_form extends moodleform_mod {

    public function definition() {
        $mform = $this->_form;

        $mform->addElement('text', 'name', get_string('activityname', 'core'), ['size' => '64']);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');

        $this->standard_intro_elements();

        // Mode
        $mform->addElement('select', 'mode', get_string('mode', 'mod_sqlarena'), [
            'practice'    => get_string('mode_practice',    'mod_sqlarena'),
            'competition' => get_string('mode_competition', 'mod_sqlarena'),
            'exam'        => get_string('mode_exam',        'mod_sqlarena'),
        ]);
        $mform->setDefault('mode', 'practice');

        // Batas waktu
        $mform->addElement('text', 'timelimit', get_string('timelimit', 'mod_sqlarena'));
        $mform->setType('timelimit', PARAM_INT);
        $mform->setDefault('timelimit', 1800);
        $mform->addHelpButton('timelimit', 'timelimit', 'mod_sqlarena');

        $this->standard_grading_coursemodule_elements();
        $this->standard_coursemodule_elements();
        $this->add_action_buttons();
    }
}
