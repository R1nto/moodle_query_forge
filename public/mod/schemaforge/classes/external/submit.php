<?php
// mod_schemaforge/classes/external/submit.php
namespace mod_schemaforge\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;

class submit extends external_api {

    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid'          => new external_value(PARAM_INT, 'Course module ID'),
            'schema_json'   => new external_value(PARAM_RAW, 'JSON skema ER diagram'),
            'generated_ddl' => new external_value(PARAM_RAW, 'DDL SQL yang digenerate'),
        ]);
    }

    public static function execute(int $cmid, string $schema_json, string $generated_ddl): array {
        global $DB, $USER, $CFG;

        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid'          => $cmid,
            'schema_json'   => $schema_json,
            'generated_ddl' => $generated_ddl,
        ]);

        [$course, $cm] = get_course_and_cm_from_cmid($params['cmid'], 'schemaforge');
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/schemaforge:submit', $context);

        $score = self::auto_score($params['schema_json']);
        $now   = time();

        $existing = $DB->get_record('schemaforge_submissions', [
            'schemaforgerid' => $cm->instance,
            'userid'         => $USER->id,
        ]);

        if ($existing) {
            $existing->schema_json   = $params['schema_json'];
            $existing->generated_ddl = $params['generated_ddl'];
            $existing->score         = $score;
            $existing->status        = 'submitted';
            $existing->timemodified  = $now;
            $DB->update_record('schemaforge_submissions', $existing);
            $subid = (int)$existing->id;
        } else {
            $subid = (int)$DB->insert_record('schemaforge_submissions', (object)[
                'schemaforgerid' => $cm->instance,
                'userid'         => $USER->id,
                'schema_json'    => $params['schema_json'],
                'generated_ddl'  => $params['generated_ddl'],
                'score'          => $score,
                'status'         => 'submitted',
                'timecreated'    => $now,
                'timemodified'   => $now,
            ]);
        }

        // Update Gradebook
        require_once($CFG->libdir . '/gradelib.php');
        grade_update(
            'mod/schemaforge',
            $course->id,
            'mod',
            'schemaforge',
            $cm->instance,
            0,
            (object)['userid' => $USER->id, 'rawgrade' => $score]
        );

        return ['success' => true, 'score' => $score, 'submissionid' => $subid];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success'      => new external_value(PARAM_BOOL,  'Berhasil dikumpulkan'),
            'score'        => new external_value(PARAM_FLOAT, 'Skor otomatis', VALUE_OPTIONAL),
            'submissionid' => new external_value(PARAM_INT,   'ID submission',  VALUE_OPTIONAL),
        ]);
    }

    private static function auto_score(string $schema_json): float {
        $score = 0.0;
        try {
            $schema   = json_decode($schema_json, true, 512, JSON_THROW_ON_ERROR);
            $nodes    = $schema['nodes'] ?? [];
            $edges    = $schema['edges'] ?? [];
            $entities = array_filter($nodes, fn($n) => in_array($n['type'], ['entity', 'weak'], true));
            $relations= array_filter($nodes, fn($n) => $n['type'] === 'relation');

            $score += min(40.0, count($entities) * 10.0);
            $score += min(20.0, count($relations) * 5.0);
            foreach ($entities as $e) {
                if (!empty(array_filter($e['attrs'] ?? [], fn($a) => $a['isPK'] ?? false))) {
                    $score += 5.0;
                }
            }
            $score += min(20.0, count($edges) * 5.0);
        } catch (\JsonException) {
            $score = 0.0;
        }
        return min(100.0, $score);
    }
}
