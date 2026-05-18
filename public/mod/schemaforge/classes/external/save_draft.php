<?php
// mod_schemaforge/classes/external/save_draft.php
// Moodle 5.1: External functions menggunakan namespace + class terpisah per fungsi
// Ini adalah cara BARU yang direkomendasikan Moodle 5.x (bukan satu class berisi semua fungsi)

namespace mod_schemaforge\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;

require_once(__DIR__ . '/../../lib.php');

/**
 * External function: simpan draft skema ER diagram siswa.
 *
 * Moodle 5.1 menggunakan namespace mod_schemaforge\external\save_draft
 * dan registrasi di db/services.php menggunakan classname penuh.
 */
class save_draft extends external_api {

    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid'        => new external_value(PARAM_INT, 'Course module ID'),
            'schema_json' => new external_value(PARAM_RAW, 'JSON skema ER diagram'),
        ]);
    }

    public static function execute(int $cmid, string $schema_json): array {
        global $DB, $USER;

        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid'        => $cmid,
            'schema_json' => $schema_json,
        ]);

        [, $cm] = get_course_and_cm_from_cmid($params['cmid'], 'schemaforge');
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/schemaforge:submit', $context);

        $existing = $DB->get_record('schemaforge_submissions', [
            'schemaforgerid' => $cm->instance,
            'userid'         => $USER->id,
        ]);

        $now = time();
        if ($existing && $existing->status === 'draft') {
            $existing->schema_json  = $params['schema_json'];
            $existing->timemodified = $now;
            $DB->update_record('schemaforge_submissions', $existing);
        } elseif (!$existing) {
            $DB->insert_record('schemaforge_submissions', (object)[
                'schemaforgerid' => $cm->instance,
                'userid'         => $USER->id,
                'schema_json'    => $params['schema_json'],
                'status'         => 'draft',
                'timecreated'    => $now,
                'timemodified'   => $now,
            ]);
        }

        return ['success' => true];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Berhasil disimpan'),
        ]);
    }
}
