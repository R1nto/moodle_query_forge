<?php
// mod_schemaforge/mod_form.php
defined('MOODLE_INTERNAL') || die();
require_once($CFG->dirroot . '/course/moodleform_mod.php');

class mod_schemaforge_mod_form extends moodleform_mod {

    public function definition() {
        global $CFG;
        $mform = $this->_form;

        // Nama aktivitas
        $mform->addElement('text', 'name', get_string('activityname', 'core'), ['size' => '64']);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');

        // Deskripsi (intro)
        $this->standard_intro_elements();

        // Batas waktu
        $mform->addElement('date_time_selector', 'duedate', get_string('duedate', 'mod_schemaforge'), ['optional' => true]);
        $mform->setDefault('duedate', 0);

        // Skor maksimum
        $mform->addElement('text', 'maxscore', get_string('maxscore', 'mod_schemaforge'));
        $mform->setType('maxscore', PARAM_INT);
        $mform->setDefault('maxscore', 100);
        $mform->addRule('maxscore', null, 'required', null, 'client');
        $mform->addRule('maxscore', null, 'numeric', null, 'client');

        $this->standard_grading_coursemodule_elements();
        $this->standard_coursemodule_elements();
        $this->add_action_buttons();
    }

    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if ($data['maxscore'] < 1 || $data['maxscore'] > 100) {
            $errors['maxscore'] = 'Skor maksimum harus antara 1 dan 100.';
        }
        return $errors;
    }
}
